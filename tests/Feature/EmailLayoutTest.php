<?php

use App\Mail\DocumentMail;
use App\Mail\InvoicePaymentMail;
use App\Models\Invoice;
use App\Models\User;
use App\Notifications\QueuedResetPassword;
use App\Notifications\TeamInvitationNotification;
use App\Support\DocumentEmail;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

// Two email layouts (#103): InvoLeaf's for account emails, the business's own for everything its client receives

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->team = $this->owner->currentTeam;
    $this->team->update([
        'name' => 'Northwind Studio', 'business_email' => 'hello@northwind.test', 'phone' => '416-555-0100',
        'address_line1' => '1 Front Street', 'city' => 'Toronto', 'province' => 'ON', 'postal_code' => 'M5J 1A1',
    ]);
    $this->invoice = Invoice::factory()->create([
        'user_id' => $this->owner->id, 'status' => 'sent', 'total' => 250, 'currency' => 'CAD',
        'date' => today()->toDateString(), 'due_date' => today()->addDays(14)->toDateString(), 'to_email' => 'client@example.test',
    ])->load('team');
});

it('sends client emails in the business’s layout, with no InvoLeaf branding', function () {
    $html = (new DocumentMail($this->invoice, 'Invoice', "Hi,\n\nHere is your invoice.\n\nThank you,\nNorthwind Studio"))->render();

    expect($html)->toContain('<title>Northwind Studio</title>')
        ->toContain('class="header-name"')
        ->toContain('1 Front Street, Toronto, ON M5J 1A1')
        ->toContain('hello@northwind.test · 416-555-0100')
        ->toContain('Sent with InvoLeaf')
        ->not->toContain('images/email/logo.png')
        ->not->toContain('All rights reserved')
        ->not->toContain('©');
    // The business signs the message once; its details sit in the footer
    expect(substr_count($html, 'hello@northwind.test'))->toBe(1);
});

it('shows the business’s logo at the top when it has one', function () {
    Storage::fake('public');
    $this->team->update(['logo_path' => UploadedFile::fake()->image('northwind.png', 200, 40)->store('logos', 'public')]);
    $html = (new DocumentMail($this->invoice->fresh()->load('team'), 'Invoice', 'Hi'))->render();

    expect($html)->toContain('class="client-logo"')->toContain('alt="Northwind Studio"')->not->toContain('class="header-name"');
});

it('sends account emails in InvoLeaf’s layout with its logo and support address', function () {
    $html = (string) (new QueuedResetPassword('token'))->toMail($this->owner)->render();

    expect($html)->toContain('images/email/logo.png')
        ->toContain('images/email/logo-on-dark.png')
        ->toContain(config('app.contact_email'))
        ->toContain('prefers-color-scheme: dark')
        ->not->toContain('All rights reserved');
});

it('keeps plain-text emails free of the app link header', function () {
    $mail = (new QueuedResetPassword('token'))->toMail($this->owner);
    $text = (string) app(Markdown::class)->renderText($mail->markdown, $mail->data());

    expect($text)->toStartWith('InvoLeaf')->not->toContain('InvoLeaf: http');
});

it('sends the client’s receipt in the business layout and the owner’s notice in InvoLeaf’s', function () {
    $payment = $this->invoice->payments()->create(['team_id' => $this->team->id, 'amount' => 250, 'paid_at' => today(), 'method' => 'stripe']);
    $receipt = InvoicePaymentMail::snapshot($this->invoice->fresh(), $payment);

    $client = (new InvoicePaymentMail($receipt, false))->render();
    expect($client)->toContain('<title>Northwind Studio</title>')->toContain('Payment receipt')
        ->toContain('View invoice')->not->toContain('images/email/logo.png');

    $owner = (new InvoicePaymentMail($receipt, true))->render();
    expect($owner)->toContain('images/email/logo.png')->toContain('Payment received')
        ->toContain('Open invoice')->toContain(route('invoices.show', $this->invoice));
});

it('still renders a receipt queued before the layouts were kept', function () {
    $payment = $this->invoice->payments()->create(['team_id' => $this->team->id, 'amount' => 250, 'paid_at' => today(), 'method' => 'stripe']);
    $receipt = collect(InvoicePaymentMail::snapshot($this->invoice->fresh(), $payment))->except(['profile', 'invoiceUrl', 'publicUrl', 'replyTo'])->all();

    expect((new InvoicePaymentMail($receipt, false))->render())->toContain('Northwind Studio')->toContain('Payment receipt')
        ->and((new InvoicePaymentMail($receipt, true))->render())->toContain('Payment received')
        ->and((new InvoicePaymentMail($receipt, false))->pdfBytes())->toStartWith('%PDF-');
});

/** What a client's email app receives: the page, and the pictures inside the email. */
function sentEmail(Mailable $mail): array
{
    config(['mail.default' => 'array']);
    Mail::mailer('array')->to('client@example.test')->sendNow($mail);
    $email = Mail::mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage();

    return [$email->getHtmlBody(), collect($email->getAttachments())->filter(fn ($part) => $part->getMediaType() === 'image')->values(), $email->getTextBody()];
}

it('sends the logo inside the email, so it shows without reaching the site and after the logo changes', function (string $type) {
    Storage::fake('public');
    $path = UploadedFile::fake()->image("logo.{$type}", 1600, 400)->store('logos/1', 'public');
    $this->team->update(['logo_path' => $path]);
    $invoice = $this->invoice->fresh()->load('team');
    $payment = $invoice->payments()->create(['team_id' => $this->team->id, 'amount' => 250, 'paid_at' => today(), 'method' => 'stripe']);

    foreach ([
        new DocumentMail($invoice, 'Invoice', 'Hi', attachPdf: false),
        new InvoicePaymentMail(InvoicePaymentMail::snapshot($invoice->fresh(), $payment), false),
    ] as $mail) {
        [$html, $images] = sentEmail($mail);

        expect($html)->toContain('src="cid:')->not->toContain($path)->and($images)->toHaveCount(1);
        // PNG, which every email app shows, at twice the size it's shown at
        [$width, $height, $format] = getimagesizefromstring($images[0]->getBody());
        expect([$width, $height, $format])->toBe([384, 96, IMAGETYPE_PNG])->and($html)->toContain('width="192"')->toContain('height="48"');
    }
})->with(['png', 'webp']);

it('shows the business’s name when its logo file is missing', function () {
    Storage::fake('public');
    $this->team->update(['logo_path' => 'logos/gone.png']);
    [$html, $images] = sentEmail(new DocumentMail($this->invoice->fresh()->load('team'), 'Invoice', 'Hi', attachPdf: false));

    expect($html)->toContain('class="header-name"')->not->toContain('logos/gone.png')->and($images)->toHaveCount(0);
});

/** The words of an email in reading order, without tags or the hidden line for the inbox. */
function emailWords(string $html): string
{
    $body = preg_replace('/<div[^>]*display: none.*?<\/div>/s', '', substr($html, (int) strpos($html, '<body')));

    return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $body)))));
}

it('reads greeting, amount, button, how to pay, then the thank you, with the number once', function () {
    $this->invoice->update(['terms' => 'E-transfer to pay@northwind.test', 'invoice_number' => 'INV-77']);
    $this->invoice->payments()->create(['team_id' => $this->team->id, 'amount' => 50, 'paid_at' => today(), 'method' => 'cash']);
    $invoice = $this->invoice->fresh()->load('team');
    $defaults = DocumentEmail::defaults($invoice);
    [$html, , $text] = sentEmail(new DocumentMail($invoice, $defaults['subject'], $defaults['message']));

    foreach ([emailWords($html), preg_replace('/\s+/u', ' ', $text)] as $words) {
        $order = array_map(fn ($part) => strpos($words, $part), ['Here is your invoice', 'Amount due', '$200.00', 'Total $250.00, $50.00 paid', 'View invoice', 'How to pay', 'Thank you, Northwind Studio']);
        expect($order)->not->toContain(false)->and($order)->toBe(collect($order)->sort()->values()->all())
            ->and(substr_count($words, 'INV-77'))->toBe(1);
    }
    expect($text)->not->toContain('**')->not->toContain('<')
        ->and($html)->toContain('$200.00 due '.$invoice->due_date->format('M j, Y')); // beside the subject in the inbox
});

it('moves only a real sign-off to the end', function (string $message, string $top, string $end) {
    expect(DocumentEmail::split($message))->toBe([$top, $end]);
})->with([
    'ours' => ["Hi,\n\nHere it is.\n\nThank you,\nAna", "Hi,\n\nHere it is.", "Thank you,\nAna"],
    'name in its own paragraph' => ["Hi,\n\nHere it is.\n\nKind regards,\n\nAna", "Hi,\n\nHere it is.", "Kind regards,\n\nAna"],
    'one line' => ["Hi,\r\n\r\nHere it is.\r\n\r\nThanks!", "Hi,\n\nHere it is.", 'Thanks!'],
    'none' => ["Hi,\n\nPlease pay by Friday.", "Hi,\n\nPlease pay by Friday.", ''],
    'a request that starts with thanks' => ["Hi,\n\nThank you for your patience while we finished the extra work. Please pay by Friday so we can order the parts.", "Hi,\n\nThank you for your patience while we finished the extra work. Please pay by Friday so we can order the parts.", ''],
    'only a thank you' => ['Thank you', 'Thank you', ''],
]);

it('says how late an overdue invoice is, in the subject and the email', function () {
    $this->invoice->update(['due_date' => today()->subDays(5)->toDateString()]);
    $invoice = $this->invoice->fresh()->load('team');
    $defaults = DocumentEmail::defaults($invoice);

    expect($defaults['reminder_subject'])->toBe("Reminder: Invoice {$invoice->invoice_number} is 5 days overdue")
        ->and($defaults['reminder_message'])->not->toContain($invoice->invoice_number);
    [$html] = sentEmail(new DocumentMail($invoice, $defaults['reminder_subject'], $defaults['reminder_message'], false, true));
    expect(emailWords($html))->toContain('5 days overdue');
});

it('puts the thank you last on a receipt, with the invoice number once', function () {
    $payment = $this->invoice->payments()->create(['team_id' => $this->team->id, 'amount' => 250, 'paid_at' => today(), 'method' => 'stripe']);
    [$html, , $text] = sentEmail(new InvoicePaymentMail(InvoicePaymentMail::snapshot($this->invoice->fresh(), $payment), false));

    foreach ([emailWords($html), preg_replace('/\s+/u', ' ', $text)] as $words) {
        expect(strpos($words, 'View invoice'))->toBeLessThan(strpos($words, 'Thank you, Northwind Studio'))
            ->and(substr_count($words, $this->invoice->invoice_number))->toBe(1);
    }
    expect($text)->not->toContain('**')->not->toContain('<');
});

it('shows names as typed in the plain-text version too', function () {
    $name = 'Smith & Sons #1 (Design_Co) *Studio* [Toronto] a\\b';
    $owner = User::factory()->create(['name' => $name]);
    $owner->currentTeam->update(['name' => $name]);
    $invitation = $owner->currentTeam->invitations()->create(['email' => 'sam@example.com', 'role' => 'viewer']);
    $mail = (new TeamInvitationNotification($invitation, 'https://example.com/join'))->toMail($owner);

    expect((string) app(Markdown::class)->renderText($mail->markdown, $mail->data()))
        ->toContain("{$name} invited you to {$name} on InvoLeaf");
});
