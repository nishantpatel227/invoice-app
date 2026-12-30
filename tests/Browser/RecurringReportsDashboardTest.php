<?php

use App\Models\Invoice;
use App\Models\RecurringProfile;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;

// Recurring schedules, reports (+ CSV exports) and the dashboard.

beforeEach(function () {
    $this->seed(DemoSeeder::class);
    $this->user = User::where('email', 'demo@involeaf.test')->first();
    $this->team = $this->user->currentTeam;
    $this->actingAs($this->user);
    $this->profile = RecurringProfile::where('team_id', $this->team->id)->firstOrFail();
    $this->menu = fn (string $name) => "[aria-label=\"Actions for {$name}\"]";
});

// ---------------------------------------------------------------- Recurring

it('lists the recurring schedule with its details', function () {
    visit('/recurring')
        ->assertSee('Recurring invoices')
        ->assertSee('Maple & Co. retainer')
        ->assertSee('Active schedules')
        ->assertSee('emailed automatically')
        ->assertNoJavaScriptErrors();
});

it('pauses and resumes a schedule', function () {
    visit('/recurring')
        ->click(($this->menu)('Maple & Co. retainer'))
        ->click('Pause')
        ->assertSee('Schedule paused')
        ->assertSee('Paused')
        ->assertNoJavaScriptErrors();

    expect($this->profile->fresh()->is_active)->toBeFalse();

    visit('/recurring')
        ->click(($this->menu)('Maple & Co. retainer'))
        ->assertDontSee('Make the next one now')
        ->click('Resume')
        ->assertSee('Schedule resumed.')
        ->assertNoJavaScriptErrors();

    expect($this->profile->fresh()->is_active)->toBeTrue();
});

it('edits a schedule in the modal', function () {
    $next = CarbonImmutable::today()->addDays(10)->toDateString();

    visit('/recurring')
        ->click(($this->menu)('Maple & Co. retainer'))
        ->click('Change schedule')
        ->assertSee('Changes apply to the next invoices it makes.')
        ->assertValue('#rc-name', 'Maple & Co. retainer')
        ->type('#rc-name', 'Maple quarterly retainer')
        ->select('#rc-freq', 'quarter')
        ->type('#rc-next', $next)
        ->uncheck('Email it to the client automatically')
        ->press('Save changes')
        ->assertSee('Recurring schedule updated.')
        ->assertSee('Maple quarterly retainer')
        ->assertNoJavaScriptErrors();

    $p = $this->profile->fresh();
    expect($p->name)->toBe('Maple quarterly retainer')
        ->and($p->frequency)->toBe('quarter')
        ->and($p->next_run_on->toDateString())->toBe($next)
        ->and((bool) $p->auto_send)->toBeFalse();
});

it('makes the next invoice now with Run now', function () {
    $before = Invoice::where('team_id', $this->team->id)->count();
    $created = $this->profile->invoices_created;

    visit('/recurring')
        ->click(($this->menu)('Maple & Co. retainer'))
        ->click('Make the next one now')
        ->assertPathBeginsWith('/invoices/')
        ->assertSee('created.')
        ->assertSee('Monthly retainer')
        ->assertNoJavaScriptErrors();

    expect(Invoice::where('team_id', $this->team->id)->count())->toBe($before + 1)
        ->and($this->profile->fresh()->invoices_created)->toBe($created + 1);
});

it('deletes a schedule after confirming and keeps its invoices', function () {
    $invoices = Invoice::where('team_id', $this->team->id)->count();

    visit('/recurring')
        ->click(($this->menu)('Maple & Co. retainer'))
        ->click('Delete schedule')
        ->assertSee('Delete this schedule?')
        ->click('[role="alertdialog"] button.btn-danger')
        ->wait(1)
        ->assertSee('Recurring schedule deleted.')
        ->assertSee('Nothing repeats yet')
        ->assertNoJavaScriptErrors();

    expect(RecurringProfile::find($this->profile->id))->toBeNull()
        ->and(Invoice::where('team_id', $this->team->id)->count())->toBe($invoices);
});

it('keeps the schedule when delete is cancelled', function () {
    visit('/recurring')
        ->click(($this->menu)('Maple & Co. retainer'))
        ->click('Delete schedule')
        ->click('Cancel')
        ->assertDontSee('Delete this schedule?')
        ->assertSee('Maple & Co. retainer')
        ->assertNoJavaScriptErrors();

    expect(RecurringProfile::find($this->profile->id))->not->toBeNull();
});

it('makes an invoice recurring from the invoice page', function () {
    $invoice = Invoice::where('team_id', $this->team->id)->whereNull('recurring_profile_id')
        ->where('status', 'sent')->firstOrFail();
    $next = CarbonImmutable::today()->addDays(20)->toDateString();
    $before = RecurringProfile::count();

    visit("/invoices/{$invoice->id}")
        ->click('[aria-label="More actions"]')
        ->click('Make recurring')
        ->assertSee('Make it recurring')
        ->assertSee($invoice->invoice_number)
        ->type('#rc-name', 'Browser test schedule')
        ->select('#rc-freq', 'week')
        ->type('#rc-next', $next)
        ->press('Start schedule')
        ->assertSee('Recurring schedule saved.')
        ->assertSee('Repeats')
        ->assertNoJavaScriptErrors();

    expect(RecurringProfile::count())->toBe($before + 1);
    $p = RecurringProfile::where('name', 'Browser test schedule')->firstOrFail();
    expect($p->frequency)->toBe('week')
        ->and($p->next_run_on->toDateString())->toBe($next)
        ->and($p->client_id)->toBe($invoice->client_id)
        ->and($invoice->fresh()->recurring_profile_id)->toBe($p->id);

    visit('/recurring')->assertSee('Browser test schedule')->assertNoJavaScriptErrors();
});

// ---------------------------------------------------------------- Reports

it('changes the reports period and the numbers update', function () {
    $today = CarbonImmutable::today();
    $year = $today->startOfYear();

    $page = visit('/reports')
        ->assertSee('Reports')
        ->assertSee('Invoiced')
        ->assertSee($year->format('M').' '.$year->day.', '.$year->year)
        ->assertSee('Sales tax collected');

    $page->select('[aria-label="Period"]', 'last_year')
        ->wait(1.5)
        ->assertQueryStringHas('preset', 'last_year')
        ->assertSee($year->subYear()->format('M j, Y'))
        ->assertSee('No invoices in this period.')
        ->assertSee('0 invoices issued')
        ->assertNoJavaScriptErrors();

    $page->select('[aria-label="Period"]', 'year')
        ->wait(1.5)
        ->assertDontSee('No invoices in this period.')
        ->assertNoJavaScriptErrors();
});

it('shows custom date inputs for a custom report range', function () {
    visit('/reports')
        ->select('[aria-label="Period"]', 'custom')
        ->assertSee('From')
        ->assertSee('To')
        ->type('input[type=date] >> nth=0', '2020-01-01')
        ->type('input[type=date] >> nth=1', '2020-01-31')
        ->wait(1.5)
        ->assertQueryStringHas('preset', 'custom')
        ->assertSee('Jan 1, 2020')
        ->assertSee('No invoices in this period.')
        ->assertNoJavaScriptErrors();
});

it('points every CSV link at the export route and each download is a CSV', function () {
    $page = visit('/reports')->click('@download-menu')->assertSee('for Excel or your accountant');

    $headers = [
        'invoices' => 'Number,Client,Issued,Due,Status,Currency,Subtotal,Discount,Shipping,Tax,"Late fee",Total,Paid,Balance',
        'payments' => 'Date,Invoice,Client,Method,Reference,Currency,Amount,Notes',
        'tax' => 'Tax,"Rate %","Taxable sales","Tax collected"',
        'aging' => 'Client,Current,"1–30 days","31–60 days","61–90 days","Over 90 days",Total',
        'clients' => 'Client,Invoices,Invoiced,Collected,"Owed now"',
    ];
    $labels = ['invoices' => 'Invoices', 'payments' => 'Payments', 'tax' => 'Tax summary', 'aging' => 'Who owes what', 'clients' => 'Sales by client'];

    foreach ($headers as $report => $header) {
        $href = $page->attribute("[role=menu] a:has-text(\"{$labels[$report]}\")", 'href');
        expect($href)->toContain("/reports/{$report}.csv");

        $response = $this->get($href);
        $response->assertOk();
        expect($response->headers->get('content-type'))->toContain('text/csv');
        expect($response->headers->get('content-disposition'))->toContain("{$report}_");
        $body = $response->streamedContent();
        expect(ltrim($body, "\xEF\xBB\xBF"))->toStartWith($header);
    }
});

it('exports the invoices CSV for the chosen period', function () {
    $invoice = Invoice::where('team_id', $this->team->id)->where('status', '!=', 'draft')->orderByDesc('date')->firstOrFail();

    $page = visit('/reports')->select('[aria-label="Period"]', 'last_year')->wait(1.5)->click('@download-menu');
    $href = $page->attribute('[role=menuitem]:has-text("Invoices")', 'href');
    expect($href)->toContain('preset=last_year');

    $body = $this->get($href)->streamedContent();
    expect($body)->not->toContain($invoice->invoice_number);

    $thisYear = $this->get('/reports/invoices.csv?preset=year')->streamedContent();
    expect($thisYear)->toContain($invoice->invoice_number);
});

// ---------------------------------------------------------------- Dashboard

it('switches the dashboard period and the range heading changes', function () {
    $today = CarbonImmutable::today();
    $monthStart = $today->startOfMonth();

    visit('/dashboard')
        ->click('This month')
        ->wait(1.5)
        ->assertSee($monthStart->format('M j').' – '.$today->endOfMonth()->format('M j, Y'))
        ->assertQueryStringHas('period', 'month')
        ->click('This year')
        ->wait(1.5)
        ->assertSee($today->startOfYear()->format('M j').' – '.$today->endOfYear()->format('M j, Y'))
        ->assertNoJavaScriptErrors();
});

it('remembers the chosen dashboard period on the next visit', function () {
    $today = CarbonImmutable::today();

    visit('/dashboard')->click('This year')->wait(1.5);

    visit('/dashboard')
        ->assertSee($today->startOfYear()->format('M j').' – '.$today->endOfYear()->format('M j, Y'))
        ->assertNoJavaScriptErrors();
});

it('shows KPI cards that link to the filtered invoice list', function () {
    visit('/dashboard')
        ->assertSee('Collected')
        ->assertSee('Outstanding')
        ->assertSee('Overdue')
        ->assertSee('Issued')
        ->click('.kpis a[href*="status=overdue"]')
        ->assertPathIs('/invoices')
        ->assertQueryStringHas('status', 'overdue')
        ->assertNoJavaScriptErrors();
});

it('draws money in as two lines, with the amounts on hover', function () {
    visit('/dashboard?period=year')
        ->wait(1.5)
        ->assertCount('[data-test=money-chart] path.line', 2)
        ->hover('[data-test=money-chart] svg')
        ->assertSeeIn('[data-test=chart-tip]', 'Collected')
        ->assertSeeIn('[data-test=chart-tip]', 'Outstanding')
        ->assertNoJavaScriptErrors();
});

it('draws the same chart on Reports, with invoiced beside collected', function () {
    visit('/reports')
        ->wait(1.5)
        ->assertCount('[data-test=money-chart] path.line', 2)
        ->hover('[data-test=money-chart] svg')
        ->assertSeeIn('[data-test=chart-tip]', 'Invoiced')
        ->assertNoJavaScriptErrors();
});

it('puts the numbers first, then the chart beside what needs attention', function () {
    $tops = visit('/dashboard')->wait(1)
        ->script("['.kpis', '[aria-labelledby=h-chart]', '[aria-labelledby=h-att]'].map((s) => document.querySelector(s).getBoundingClientRect().top)");

    expect($tops[0])->toBeLessThan($tops[1])->and(abs($tops[1] - $tops[2]))->toBeLessThan(2);
});

it('fits the four numbers and the start of the chart on a phone screen', function () {
    $page = visit('/dashboard')->resize(390, 844)->wait(1.5);

    expect($page->script("document.querySelector('.kpis').offsetHeight"))->toBeLessThanOrEqual(300)
        ->and($page->script("document.querySelector('[aria-labelledby=h-chart]').getBoundingClientRect().top"))->toBeLessThan(560)
        ->and($page->script('document.documentElement.scrollWidth - innerWidth'))->toBeLessThanOrEqual(0);
});

it('opens the overdue invoices of the period from the ring chart', function () {
    visit('/dashboard?period=year')
        ->click('[data-test=invoiced] a:has-text("Overdue")')
        ->assertPathIs('/invoices')
        ->assertQueryStringHas('status', 'overdue')
        ->assertQueryStringHas('from', CarbonImmutable::today()->startOfYear()->toDateString())
        ->assertNoJavaScriptErrors();
});

it('offers a currency only to a business that invoices in more than one', function () {
    visit('/dashboard?period=year')->assertVisible('@currency');

    Invoice::where('team_id', $this->team->id)->where('currency', '!=', 'CAD')->get()->each->delete();

    visit('/dashboard?period=year')->assertSee('Collected')->assertMissing('@currency')->assertNoJavaScriptErrors();
});

it('opens the invoice from a needs-attention row', function () {
    $invoice = Invoice::where('team_id', $this->team->id)->overdue()->orderBy('due_date')->firstOrFail();

    visit('/dashboard')
        ->assertSee('Needs attention')
        ->assertSee($invoice->invoice_number)
        ->click("section[aria-labelledby=\"h-att\"] a.flex-1[href=\"/invoices/{$invoice->id}\"]")
        ->assertPathIs("/invoices/{$invoice->id}")
        ->assertSee($invoice->invoice_number)
        ->assertNoJavaScriptErrors();
});

it('opens a draft’s email from the needs-attention list, without marking it sent', function () {
    // One draft has its own row; more are grouped
    $draft = Invoice::where('team_id', $this->team->id)->where('status', 'draft')->latest('id')->firstOrFail();
    Invoice::where('team_id', $this->team->id)->where('status', 'draft')->whereKeyNot($draft->id)->get()->each->delete();

    visit('/dashboard')
        ->assertSee('Needs attention')
        ->assertSee('Not sent')
        ->click('@send-draft')
        ->assertPathIs("/invoices/{$draft->id}")
        ->assertVisible('[role=dialog]')
        ->assertNoJavaScriptErrors();

    expect($draft->fresh()->status)->toBe('draft');
});

it('keeps the one draft under Needs attention, however many invoices are late', function (int $width) {
    $drafts = Invoice::where('team_id', $this->team->id)->where('status', 'draft')->latest('id')->get();
    $drafts->skip(1)->each->delete();
    Invoice::whereKey(Invoice::where('team_id', $this->team->id)->where('status', 'paid')->take(6)->pluck('id'))
        ->update(['status' => 'sent', 'amount_paid' => 0, 'due_date' => today()->subDays(5)->toDateString()]);

    visit('/dashboard')->resize($width, 900)
        ->assertSee('Not sent')
        ->assertVisible('@send-draft')
        ->assertSee('View all');
})->with([390, 1280]);
