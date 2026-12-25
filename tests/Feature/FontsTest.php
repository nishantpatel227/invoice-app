<?php

use App\Models\User;
use App\Notifications\QueuedResetPassword;

// The fonts ship with the app: nothing asks Google Fonts for them (#117)

it('never links to Google Fonts from the stylesheet, pages or emails', function () {
    $css = file_get_contents(resource_path('css/app.css'));
    $page = $this->get('/login')->getContent();
    $email = (string) (new QueuedResetPassword('token'))->toMail(User::factory()->create())->render();

    foreach ([$css, $page, $email] as $source) {
        expect($source)->not->toContain('fonts.googleapis.com')->not->toContain('fonts.gstatic.com');
    }
    expect($css)->toContain("@import '@fontsource-variable/work-sans'")->toContain("@import '@fontsource-variable/mona-sans/wdth.css'");
});
