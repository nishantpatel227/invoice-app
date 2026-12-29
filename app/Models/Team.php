<?php

namespace App\Models;

use App\Enums\Feature;
use App\Services\StripeBilling;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * @property-read Membership $pivot The membership row (with role) when loaded through a team/member relation
 * @property string $plan free or paid (the subscription; a trial is trial_ends_at)
 * @property Carbon|null $trial_ends_at
 * @property Carbon|null $subscription_renews_at
 * @property Carbon|null $payment_failed_at
 * @property Carbon|null $free_pro_until
 */
class Team extends Model
{
    use HasFactory;

    /** What each role may do. Owner is the person who created the team. */
    public const ROLES = [
        'owner' => ['label' => 'Owner', 'description' => 'Everything, including people and team settings.'],
        'accountant' => ['label' => 'Accountant', 'description' => 'Create, edit, send and delete invoices and clients.'],
        'viewer' => ['label' => 'Viewer', 'description' => 'See invoices, clients and reports. Can’t change anything.'],
    ];

    /** Roles an owner can give to someone else. */
    public const ASSIGNABLE_ROLES = ['accountant', 'viewer'];

    protected $fillable = [
        'name', 'personal_team', 'plan', 'trial_ends_at', 'trial_reminder_sent_at', 'trial_ended_sent_at', 'logo_path', 'business_email', 'phone', 'website', 'address_line1', 'address_line2',
        'city', 'province', 'postal_code', 'country', 'tax_number', 'default_currency', 'timezone', 'default_terms_days',
        'default_tax_code', 'custom_tax_name', 'custom_tax_rate', 'setup_completed_at', 'default_notes', 'default_terms', 'invoice_prefix', 'estimate_prefix', 'number_padding',
        'reminders_enabled', 'reminder_days', 'reminder_before_days', 'late_fee', 'late_fee_type', 'late_fee_days', 'late_fee_auto', 'late_fee_since', 'email_subject', 'email_message', 'stripe_secret', 'stripe_webhook_secret',
    ];

    protected $hidden = ['stripe_secret', 'stripe_webhook_secret'];

    protected function casts(): array
    {
        return [
            'personal_team' => 'boolean',
            'reminders_enabled' => 'boolean',
            'reminder_days' => 'array',
            'reminder_before_days' => 'integer',
            'late_fee' => 'float',
            'late_fee_days' => 'integer',
            'late_fee_auto' => 'boolean',
            'late_fee_since' => 'date:Y-m-d',
            'default_terms_days' => 'integer',
            'number_padding' => 'integer',
            'custom_tax_rate' => 'float',
            'setup_completed_at' => 'datetime',
            'trial_ends_at' => 'datetime',
            'trial_reminder_sent_at' => 'datetime',
            'trial_ended_sent_at' => 'datetime',
            'subscription_renews_at' => 'datetime',
            'subscription_cancels' => 'boolean',
            'payment_failed_at' => 'datetime',
            'free_pro_until' => 'datetime',
            'stripe_secret' => 'encrypted',
            'stripe_webhook_secret' => 'encrypted',
        ];
    }

    /** Who has a seat, worked out once per seat limit: see seatedUserIds(). */
    private array $seatedIds = [];

    public function onTrial(): bool
    {
        return $this->plan !== 'paid' && $this->trial_ends_at?->isFuture() === true;
    }

    /**
     * The 30-day trial is offered once: to the team made at sign-up, if it has never had a trial or a subscription.
     * Teams made later start on the free plan and stay there until they subscribe.
     */
    public function canStartTrial(): bool
    {
        return $this->personal_team && $this->trial_ends_at === null && $this->plan !== 'paid' && blank($this->stripe_subscription_id);
    }

    /** Start the trial now (check canStartTrial() first): every paid feature and seat until trial_ends_at. */
    public function startTrial(): void
    {
        $this->forceFill([
            'trial_ends_at' => now()->addDays((int) config('plans.trial_days')),
            'trial_reminder_sent_at' => null,
            'trial_ended_sent_at' => null,
        ])->save();
    }

    /** Pro from InvoLeaf with nothing to pay (admin area), until free_pro_until when that's set (plans:end-free-pro). */
    public function hasFreePro(): bool
    {
        return $this->plan === 'paid' && ! in_array($this->subscription_status, StripeBilling::PAID_STATUSES, true);
    }

    /** The plan whose features and seats apply now: paid while subscribed or on trial, otherwise free. */
    public function currentPlan(): string
    {
        return $this->plan === 'paid' || $this->onTrial() ? 'paid' : 'free';
    }

    public function canUse(Feature $feature): bool
    {
        return in_array($feature->value, config("plans.plans.{$this->currentPlan()}.features", []), true);
    }

    /** Whether one more client or product can be saved: always on Pro, up to the limit on Free. */
    public function hasRoomFor(Feature $feature): bool
    {
        if ($this->canUse($feature)) {
            return true;
        }

        return match ($feature) {
            Feature::Clients => $this->clients()->count() < $feature->freeLimit(),
            Feature::Products => $this->products()->count() < $feature->freeLimit(),
            default => false,
        };
    }

    /**
     * The clients or products new invoices can use: null for all of them (Pro), else the newest, up to the free
     * plan's limit. After a trial the rest are kept but locked, until there's room or the team is on Pro.
     *
     * @return list<int>|null
     */
    public function usableIds(Feature $feature): ?array
    {
        if ($this->canUse($feature)) {
            return null;
        }
        $saved = $feature === Feature::Products ? $this->products()->where('is_active', true) : $this->clients();

        return $saved->orderByDesc('id')->limit($feature->freeLimit())->pluck('id')->all();
    }

    /** People who can use the team, the owner included. */
    public function seatLimit(): int
    {
        return (int) config("plans.plans.{$this->currentPlan()}.seats", 1);
    }

    /**
     * The owner, then teammates in the order they joined, up to the seat limit. People past the limit stay
     * members (the owner sees them on the team page) but can't open the team until there's room again.
     *
     * @return list<int>
     */
    public function seatedUserIds(): array
    {
        $limit = $this->seatLimit();

        return $this->seatedIds[$limit] ??= $this->users()
            ->orderByRaw('users.id = ? desc', [$this->user_id])
            ->orderBy('team_user.created_at')->orderBy('team_user.id')
            ->limit($limit)
            ->pluck('users.id')->all();
    }

    public function hasSeatFor(User $user): bool
    {
        return $user->id === $this->user_id || in_array($user->id, $this->seatedUserIds(), true);
    }

    /** Room to invite someone: members and pending invitations together stay within the seat limit. */
    public function hasRoomForAnother(): bool
    {
        return $this->users()->count() + $this->invitations()->count() < $this->seatLimit();
    }

    /** The plan as the front end sees it: which features are on, the trial and the seats. */
    public function planSummary(): array
    {
        return [
            'name' => $this->currentPlan(),
            'subscribed' => $this->plan === 'paid',
            'onTrial' => $this->onTrial(),
            // Never had a trial: the upgrade prompts offer one
            'canStartTrial' => $this->canStartTrial(),
            'trialDays' => (int) config('plans.trial_days'),
            'trialEndsAt' => $this->onTrial() ? $this->trial_ends_at->toIso8601String() : null,
            // For the "your trial ended" message: only when the team is now on the free plan
            'trialEndedAt' => $this->currentPlan() === 'free' && $this->trial_ends_at?->isPast() ? $this->trial_ends_at->toIso8601String() : null,
            // A payment failed and Stripe is retrying: still paid, but the card needs updating
            'pastDue' => $this->subscription_status === 'past_due',
            // Cancelled: paid until this date, then free
            'endsAt' => $this->plan === 'paid' && $this->subscription_cancels ? $this->subscription_renews_at?->toIso8601String() : null,
            // Pro for free, with an end date
            'freeUntil' => $this->hasFreePro() ? $this->free_pro_until?->toIso8601String() : null,
            'seats' => $this->seatLimit(),
            // How many can be saved on this plan; null = no limit
            'limits' => collect([Feature::Clients, Feature::Products])
                ->mapWithKeys(fn (Feature $f) => [$f->value => $this->canUse($f) ? null : $f->freeLimit()])->all(),
            'features' => collect(Feature::cases())->mapWithKeys(fn (Feature $f) => [$f->value => $this->canUse($f)])->all(),
        ];
    }

    /** The business's details for invoices, emails and the client portal. */
    public function businessProfile(): array
    {
        return [
            'name' => $this->name,
            'email' => $this->business_email,
            'phone' => $this->phone,
            'website' => $this->website,
            'address' => $this->addressLines(),
            'tax_number' => $this->tax_number,
            'tax_label' => $this->taxLabel(),
            'logo_url' => $this->logoUrl(),
            'logo_path' => $this->logo_path,
        ];
    }

    /** What the tax number is called on invoices and statements: GST/HST in Canada (the default), else plain "Tax no." (#112) */
    public function taxLabel(): string
    {
        return ! $this->country || strcasecmp(trim($this->country), 'Canada') === 0 ? 'GST/HST' : 'Tax no.';
    }

    public function addressLines(): array
    {
        return array_values(array_filter([
            $this->address_line1,
            $this->address_line2,
            trim(implode(' ', array_filter([$this->city ? $this->city.($this->province ? ',' : '') : null, $this->province, $this->postal_code]))),
            $this->country && strcasecmp($this->country, 'Canada') !== 0 ? $this->country : null,
        ]));
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path ? Storage::disk('public')->url($this->logo_path) : null;
    }

    /** The chosen time zone, else the province's biggest city's, else UTC. Not timeZone(): Eloquent would take that for the column. */
    public function localTimeZone(): string
    {
        return $this->timezone ?: config('taxes.timezones')[strtoupper((string) $this->province)] ?? config('app.timezone');
    }

    /** Overdue reminders: days after the due date. */
    public function reminderSchedule(): array
    {
        $days = collect($this->reminder_days ?: [3, 10, 30])->map(fn ($d) => (int) $d)->filter(fn ($d) => $d > 0)->unique()->sort()->values();

        return $days->all();
    }

    /** Both keys: the secret to start a payment, the webhook secret to hear that it went through. */
    public function acceptsOnlinePayments(): bool
    {
        return filled($this->stripe_secret) && filled($this->stripe_webhook_secret);
    }

    /** Keys saved and the plan includes online payments: clients see "Pay now". */
    public function takesOnlinePayments(): bool
    {
        return $this->acceptsOnlinePayments() && $this->canUse(Feature::OnlinePayments);
    }

    /** Teams on Pro or a trial, for scheduled jobs (same rule as currentPlan()). None for a blocked owner: nothing goes out for them. */
    public function scopeWithPaidFeatures(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->where('plan', 'paid')->orWhere('trial_ends_at', '>', now()))
            ->whereDoesntHave('owner', fn ($q) => $q->whereNotNull('blocked_at'));
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsToMany<User, $this, Membership, 'pivot'> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->using(Membership::class)->withPivot('role')->withTimestamps();
    }

    /** @return HasMany<TeamInvitation, $this> */
    public function invitations(): HasMany
    {
        return $this->hasMany(TeamInvitation::class);
    }

    /** @return HasMany<Invoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /** @return HasMany<Client, $this> */
    public function clients(): HasMany
    {
        return $this->hasMany(Client::class);
    }

    /** @return HasMany<Estimate, $this> */
    public function estimates(): HasMany
    {
        return $this->hasMany(Estimate::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** @return HasMany<Expense, $this> */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    /** @return HasMany<Product, $this> */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /** @return HasMany<RecurringProfile, $this> */
    public function recurringProfiles(): HasMany
    {
        return $this->hasMany(RecurringProfile::class);
    }

    /** Remove someone; if this was the team they had open, they land back on their own. */
    public function removeUser(User $user): void
    {
        $this->users()->detach($user);

        if ($user->current_team_id === $this->id) {
            $user->switchTeam($user->personalTeam());
        }
    }

    /** Delete the team with its invoices and clients; members fall back to their own team. A subscription stops too. */
    public function purge(): void
    {
        if ($this->stripe_subscription_id && in_array($this->subscription_status, StripeBilling::PAID_STATUSES, true)) {
            try {
                app(StripeBilling::class)->cancelNow($this);
            } catch (\Throwable $e) {
                report($e); // don't keep the team because Stripe didn't answer; cancel it in the Stripe dashboard
            }
        }

        DB::transaction(function () {
            $members = $this->users()->get();
            $this->users()->detach();

            foreach ($members as $member) {
                if ($member->current_team_id === $this->id) {
                    $member->forceFill(['current_team_id' => $member->personalTeam()?->id])->save();
                }
            }

            $this->delete();
        });

        Storage::disk('local')->deleteDirectory("receipts/{$this->id}");
        Storage::disk('local')->deleteDirectory("attachments/{$this->id}");
    }
}
