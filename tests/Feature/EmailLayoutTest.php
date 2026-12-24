<?php

use App\Mail\DocumentMail;
use App\Mail\InvoicePaymentMail;
use App\Models\Invoice;
use App\Models\User;
use App\Notifications\QueuedResetPassword;
use Illuminate\Mail\Markdown;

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
    $this->team->update(['logo_path' => 'logos/northwind.png']);
    $html = (new DocumentMail($this->invoice->fresh()->load('team'), 'Invoice', 'Hi'))->render();

    expect($html)->toContain('logos/northwind.png')->toContain('alt="Northwind Studio"')->not->toContain('class="header-name"');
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
