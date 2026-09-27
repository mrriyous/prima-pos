<?php

namespace Tests\Feature;

use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LegalPagesTest extends TestCase
{
    public function test_terms_and_privacy_pages_are_public(): void
    {
        $this->get('/terms')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('legal/Show')
                ->where('document.title', 'Syarat dan Ketentuan'));

        $this->get('/privacy-policy')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('legal/Show')
                ->where('document.title', 'Kebijakan Privasi')
                ->where('document.related.href', '/terms'));
    }
}
