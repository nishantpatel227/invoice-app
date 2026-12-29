<?php

use App\Models\User;
use App\Notifications\ChangedBySupport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

it('carries the InvoLeaf logo inside its own emails', function () {
    User::factory()->create()->notifyNow(new ChangedBySupport('Support changed something.'));
    $email = Mail::mailer()->getSymfonyTransport()->messages()->last()->getOriginalMessage();

    expect($email->getHtmlBody())->not->toContain('images/email/logo');
    preg_match_all('/<img src="cid:([^"]+)"/', $email->getHtmlBody(), $found);
    expect($found[1])->toHaveCount(2)
        ->and(collect($email->getAttachments())->map->getMediaType()->all())->toBe(['image', 'image']);
});
