<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * @property-read Membership $pivot The membership row (with role) when loaded through a team/member relation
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
        'name', 'personal_team', 'logo_path', 'business_email', 'phone', 'website', 'address_line1', 'address_line2',
        'city', 'province', 'postal_code', 'country', 'tax_number', 'default_currency', 'default_terms_days',
        'default_tax_code', 'custom_tax_name', 'custom_tax_rate', 'setup_completed_at', 'default_notes', 'default_terms', 'invoice_prefix', 'estimate_prefix', 'number_padding',
        'reminders_enabled', 'reminder_days', 'email_subject', 'email_message', 'stripe_secret', 'stripe_webhook_secret',
    ];

    protected $hidden = ['stripe_secret', 'stripe_webhook_secret'];

    protected function casts(): array
    {
        return [
            'personal_team' => 'boolean',
            'reminders_enabled' => 'boolean',
            'reminder_days' => 'array',
            'default_terms_days' => 'integer',
            'number_padding' => 'integer',
            'custom_tax_rate' => 'float',
            'setup_completed_at' => 'datetime',
            'stripe_secret' => 'encrypted',
            'stripe_webhook_secret' => 'encrypted',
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
            'logo_url' => $this->logoUrl(),
        ];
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

    /** Delete the team with its invoices and clients; members fall back to their own team. */
    public function purge(): void
    {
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
    }
}
