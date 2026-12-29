<?php

use App\Models\Client;
use App\Models\Estimate;
use App\Models\Invoice;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;

// The client's side: no account, just private links.

beforeEach(fn () => $this->seed(DemoSeeder::class));

function sentEstimate(): Estimate
{
    $estimate = Estimate::where('status', 'sent')->whereNull('converted_invoice_id')->firstOrFail();
    $estimate->forceFill(['valid_until' => today()->addDays(10)])->saveQuietly();

    return $estimate;
}

it('shows the client their invoice with the amount due and a PDF link', function () {
    $invoice = Invoice::where('status', 'sent')->where('balance', '>', 0)->firstOrFail();

    visit($invoice->publicUrl())
        ->assertSee($invoice->invoice_number)
        ->assertSee('Balance due')
        ->assertSeeLink('Download PDF')
        ->assertAttributeContains('a[href$="/pdf"]', 'href', '/i/'.$invoice->public_token.'/pdf')
        ->assertDontSee('Accept estimate')
        ->assertNoJavaScriptErrors();
});

it('does not offer Pay now without Stripe keys', function () {
    $invoice = Invoice::where('status', 'sent')->where('balance', '>', 0)->firstOrFail();
    expect($invoice->team->acceptsOnlinePayments())->toBeFalse();

    visit($invoice->publicUrl())
        ->assertSee('Balance due')
        ->assertDontSee('now')
        ->assertDontSee('Secure card payment')
        ->assertNoJavaScriptErrors();
});

it('records that the client viewed the invoice, once', function () {
    $invoice = Invoice::where('status', 'sent')->whereNull('viewed_at')->firstOrFail();

    visit($invoice->publicUrl())->assertSee($invoice->invoice_number)->assertNoJavaScriptErrors();

    expect($invoice->fresh()->viewed_at)->not->toBeNull();
    expect(Activity::where('subject_id', $invoice->id)->where('event', 'viewed')->count())->toBe(1);
});

it('lets the client accept an estimate', function () {
    $estimate = sentEstimate();

    visit($estimate->publicUrl())
        ->assertSee($estimate->invoice_number)
        ->assertSee('Accept estimate')
        ->click('Accept estimate')
        ->assertSee('Accept this estimate?')
        ->click('Accept')
        ->assertSee('You accepted this estimate')
        ->assertDontSee('Accept estimate')
        ->assertNoJavaScriptErrors();

    expect($estimate->fresh()->status)->toBe('accepted');
    $entry = Activity::where('subject_id', $estimate->id)->where('event', 'accepted')->first();
    expect($entry)->not->toBeNull();
    expect($entry->description)->toContain($estimate->invoice_number);
});

it('lets the client decline an estimate with a reason', function () {
    $estimate = sentEstimate();

    visit($estimate->publicUrl())
        ->click('Decline')
        ->assertSee('Decline this estimate?')
        ->type('[role=dialog] textarea', 'Budget is frozen this quarter')
        ->click('[role=dialog] button[type=submit]')
        ->assertDontSee('Decline this estimate?')
        ->assertDontSee('Accept estimate')
        ->assertNoJavaScriptErrors();

    expect($estimate->fresh()->status)->toBe('declined');
    $entry = Activity::where('subject_id', $estimate->id)->where('event', 'declined')->first();
    expect($entry)->not->toBeNull();
    expect($entry->properties['comment'])->toBe('Budget is frozen this quarter');
});

it('lets the client decline an estimate without a reason', function () {
    $estimate = sentEstimate();

    visit($estimate->publicUrl())
        ->click('Decline')
        ->click('[role=dialog] button[type=submit]')
        ->assertDontSee('Accept estimate')
        ->assertNoJavaScriptErrors();

    expect($estimate->fresh()->status)->toBe('declined');
});

it('can back out of answering an estimate', function () {
    $estimate = sentEstimate();

    visit($estimate->publicUrl())
        ->click('Accept estimate')
        ->click('Cancel')
        ->assertSee('Accept estimate')
        ->assertNoJavaScriptErrors();

    expect($estimate->fresh()->status)->toBe('sent');
});

it('shows no buttons on an estimate that is already answered', function () {
    $estimate = Estimate::where('status', 'declined')->firstOrFail();

    visit($estimate->publicUrl())
        ->assertSee($estimate->invoice_number)
        ->assertDontSee('Accept estimate')
        ->assertSeeLink('Download PDF')
        ->assertNoJavaScriptErrors();
});

it('lists everything for one client on their page', function () {
    $invoice = Invoice::where('status', 'sent')->where('balance', '>', 0)->firstOrFail();
    $client = $invoice->client;
    $estimate = Estimate::where('client_id', $client->id)->where('status', '!=', 'draft')->first();

    $page = visit($client->portalUrl())
        ->assertSee($client->name)
        ->assertSee($invoice->invoice_number)
        ->assertNoJavaScriptErrors();

    if ($estimate) {
        $page->assertSee($estimate->invoice_number);
    }

    $draft = Invoice::where('client_id', $client->id)->where('status', 'draft')->first();
    if ($draft) {
        $page->assertDontSee($draft->invoice_number);
    }

    // And from the client page into one document
    $page->click($invoice->invoice_number)->assertPathBeginsWith('/i/')->assertSee('Balance due')->assertNoJavaScriptErrors();
});

it('404s drafts and unknown links in the portal', function () {
    $draft = Invoice::where('status', 'draft')->firstOrFail();
    $draft->publicUrl();

    $this->get('/i/'.$draft->fresh()->public_token)->assertNotFound();
    $this->get('/i/'.$draft->fresh()->public_token.'/pdf')->assertNotFound();
    $this->get('/i/nope-not-a-token')->assertNotFound();
    $this->get('/portal/nope-not-a-token')->assertNotFound();

    visit('/i/'.$draft->fresh()->public_token)->assertDontSee($draft->invoice_number);
});

it('does not let a client answer a draft or an already-converted estimate', function () {
    $converted = Estimate::whereNotNull('converted_invoice_id')->firstOrFail();
    $converted->publicUrl();

    $this->post('/i/'.$converted->fresh()->public_token.'/respond', ['decision' => 'declined'])->assertNotFound();
    expect($converted->fresh()->status)->not->toBe('declined');
});

it('tells the client a paid invoice is already paid when they open its pay link', function () {
    $invoice = Invoice::where('status', 'paid')->firstOrFail();

    visit(route('portal.pay-link', $invoice->getRawOriginal('public_token')))
        ->assertPathIs('/i/'.$invoice->getRawOriginal('public_token'))
        ->assertSee('This invoice is already paid. Thank you!')
        ->assertSee($invoice->invoice_number)
        ->assertNoJavaScriptErrors();
});

it('shows the invoice with a note when the business does not take card payments', function () {
    $invoice = Invoice::where('status', 'sent')->where('total', '>', 0)->firstOrFail();
    $invoice->team->update(['stripe_secret' => null, 'stripe_webhook_secret' => null]);

    visit(route('portal.pay-link', $invoice->getRawOriginal('public_token')))
        ->assertSee('Online payment isn’t available for this invoice')
        ->assertNoJavaScriptErrors();
});

it('keeps the business monogram, raised buttons and browser bar right at night (#134)', function () {
    $invoice = Invoice::where('status', 'sent')->where('balance', '>', 0)->firstOrFail();
    $invoice->team->update(['logo_path' => null]);

    // The monogram tile stands out from the dark page (ice on dark, not navy on dark)
    $contrast = <<<'JS'
        (() => {
            const lum = (c) => { const [r, g, b] = c.match(/\d+/g).slice(0, 3).map((v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; }); return 0.2126 * r + 0.7152 * g + 0.0722 * b; };
            const tile = document.querySelector('header span.rounded-md');
            const a = lum(getComputedStyle(tile).backgroundColor), b = lum(getComputedStyle(document.body).backgroundColor);
            return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05) >= 3;
        })()
        JS;

    visit($invoice->publicUrl())->inDarkMode()
        ->assertScript($contrast)
        ->assertScript("getComputedStyle(document.querySelector('.btn-secondary, .btn-duo.quiet') ?? document.body).boxShadow.includes('inset') || !document.querySelector('.btn-secondary, .btn-duo.quiet')")
        ->assertScript("new Promise((r) => setTimeout(() => r(document.querySelector('meta[name=\"theme-color\"]')?.content.startsWith('rgb')), 300))")
        ->assertNoJavaScriptErrors();
});

it('lines up headers and content on one 16px page edge on phones (#126)', function () {
    $invoice = Invoice::where('status', 'sent')->where('balance', '>', 0)->firstOrFail();
    $edge = "(() => { const l = (s) => Math.round(document.querySelector(s).getBoundingClientRect().left); return [l('header > *'), l('main h1, main [data-paper], main > *')]; })()";

    foreach (['/', '/pricing', '/privacy', $invoice->publicUrl()] as $url) {
        visit($url)->on()->mobile()
            ->assertScript("JSON.stringify($edge) === '[16,16]'")
            ->assertNoJavaScriptErrors();
    }
});

it('stacks line items and contact details on a phone (#131)', function () {
    $invoice = Invoice::where('status', 'sent')->where('balance', '>', 0)->firstOrFail();
    $invoice->team->update(['email' => 'hello@maple.test', 'phone' => '555-0100']);

    visit($invoice->publicUrl())->on()->mobile()
        // Two columns: description (with quantity × rate under it) and amount
        ->assertScript("[...document.querySelectorAll('[data-paper] thead th')].filter((th) => th.offsetParent).length === 2")
        ->assertScript("getComputedStyle(document.querySelector('[data-test=line-detail]')).display !== 'none'")
        ->assertScript("document.querySelector('[data-paper] [role=region]').scrollWidth <= document.querySelector('[data-paper] [role=region]').clientWidth")
        // Contact details one per line, with no separators shown
        ->assertScript("getComputedStyle(document.querySelector('[data-test=contact]')).flexDirection === 'column'")
        ->assertScript("![...document.querySelectorAll('[data-test=contact] [aria-hidden]')].some((el) => el.offsetParent)")
        ->assertNoJavaScriptErrors();

    visit($invoice->publicUrl())
        ->assertScript("[...document.querySelectorAll('[data-paper] thead th')].filter((th) => th.offsetParent).length >= 4");
});

it('shows each date once on the invoice: no second due date in the amount panel', function () {
    $invoice = Invoice::where('status', 'sent')->where('balance', '>', 0)->whereNotNull('due_date')->where('deposit', 0)->firstOrFail();
    $due = $invoice->due_date->format('M j, Y');

    visit($invoice->publicUrl())
        ->assertScript("document.querySelector('[data-paper]').innerText.split('{$due}').length - 1", 1)
        ->assertDontSee('Payment details:')
        ->assertNoJavaScriptErrors();

    $html = view('invoices.print', [
        'invoice' => $invoice->load(['items', 'client', 'team', 'payments']), 'business' => $invoice->team->businessProfile(), 'logo' => null,
        'taxLabels' => collect(config('taxes.codes'))->map(fn ($t) => $t['label']), 'link' => null, 'guest' => false,
    ])->render();
    expect(substr_count($html, $due))->toBe(1);
});

it('shows one tax once, in the totals, and a tax per line only when the lines differ (#183)', function () {
    $invoice = Invoice::where('status', 'sent')->where('balance', '>', 0)->whereHas('items', fn ($q) => $q->where('tax_code', '!=', 'none'))->has('items', '>=', 2)->firstOrFail(); // two lines, so one can differ
    $invoice->items()->update(['tax_code' => $invoice->items()->value('tax_code')]); // every line the same tax
    $pdf = fn () => view('invoices.print', [
        'invoice' => $invoice->fresh()->load(['items', 'client', 'team', 'payments']), 'business' => $invoice->team->businessProfile(), 'logo' => null,
        'taxLabels' => collect(config('taxes.codes'))->map(fn ($t) => $t['label']), 'link' => null, 'guest' => false,
    ])->render();

    visit($invoice->publicUrl())
        ->assertScript("[...document.querySelectorAll('[data-paper] tbody td')].some((td) => td.textContent.includes(' · GST'))", false)
        ->assertScript("[...document.querySelectorAll('[data-paper] th')].some((th) => th.textContent.trim() === 'Tax')", false)
        ->assertNoJavaScriptErrors();
    expect($pdf())->not->toContain('class="r tax-tag"');

    // One line untaxed: now the lines differ, so each shows its tax
    $invoice->items()->first()->update(['tax_code' => 'none']);
    visit($invoice->publicUrl())
        ->assertScript("[...document.querySelectorAll('[data-paper] th')].some((th) => th.textContent.trim() === 'Tax')", true)
        ->assertNoJavaScriptErrors();
    expect($pdf())->toContain('class="r tax-tag"');
});

it('keeps a dark logo readable at night, on the phone header and the client page', function () {
    $invoice = Invoice::where('status', 'sent')->whereNotNull('client_id')->where('balance', '>', 0)->firstOrFail();
    Storage::fake('public');
    Storage::disk('public')->put('logos/wide.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="200" height="40"><rect width="200" height="40" fill="#12262b"/></svg>');
    $invoice->team->update(['logo_path' => 'logos/wide.svg']);

    $page = visit($invoice->publicUrl())->on()->mobile()->inDarkMode();
    expect($page->script("getComputedStyle(document.querySelector('header img')).backgroundColor"))->toBe('rgb(255, 255, 255)');
    // The day/night switch keeps its size: its colour doesn't fill the tap area around it
    // (one value per background layer, or one for all of them, depending on the browser version)
    expect($page->script("getComputedStyle(document.querySelector('[data-test=theme-switch]')).backgroundClip.split(', ').every((v) => v === 'padding-box')"))->toBeTrue();
    $page->assertNoJavaScriptErrors();
});

it('shows the business, the status and each payment once on a computer', function () {
    $invoice = Invoice::where('status', 'sent')->where('amount_paid', '>', 0)->firstOrFail();

    visit($invoice->publicUrl())->on()->desktop()
        ->assertScript("getComputedStyle(document.querySelector('header')).display", 'none') // the invoice itself has the logo and name
        ->assertScript("document.querySelectorAll('.badge').length", 1)
        ->assertDontSee('Payments received') // the invoice lists them under its total
        ->assertNoJavaScriptErrors();
});

it('offers to copy payment details only when there is something to copy', function () {
    $invoice = Invoice::where('status', 'sent')->where('balance', '>', 0)->firstOrFail();
    $invoice->team->update(['business_email' => 'pay@example.com']);

    $invoice->update(['terms' => 'E-transfer']);
    visit($invoice->publicUrl())
        ->assertDontSee('Copy payment details')
        ->assertAttributeContains('[data-test=how-to-pay] a', 'href', 'mailto:pay@example.com');

    $invoice->update(['terms' => 'E-transfer to pay@example.com']);
    visit($invoice->publicUrl())->assertSee('Copy payment details')->assertNoJavaScriptErrors();
});

it('shows the same initials at the top of the client page as on the document', function () {
    $estimate = sentEstimate();
    $estimate->team->forceFill(['name' => 'Milestone Test Studio'])->save();
    $page = visit($estimate->publicUrl())->on()->mobile()->assertSeeIn('header span.rounded-md', 'MT')->assertSeeIn('[data-paper]', 'MT');
    $page->assertNoJavaScriptErrors()->screenshot(true, 'fix-client-estimate');
});
