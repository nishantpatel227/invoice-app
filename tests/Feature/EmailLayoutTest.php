<?php

use App\Mail\DocumentMail;
use App\Mail\InvoicePaymentMail;
use App\Models\Invoice;
use App\Models\User;
use App\Notifications\QueuedResetPassword;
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
        ->toContain('Open invoice '.$this->invoice->invoice_number)->toContain(route('invoices.show', $this->invoice));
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

    return [$email->getHtmlBody(), collect($email->getAttachments())->filter(fn ($part) => $part->getMediaType() === 'image')->values()];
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
