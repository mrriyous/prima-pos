<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

class LegalController extends Controller
{
    public function termsConditions(): Response
    {
        return $this->document('legal.terms-conditions');
    }

    public function privacyPolicy(): Response
    {
        return $this->document('legal.privacy-policy');
    }

    private function document(string $key): Response
    {
        $document = trans($key);
        abort_unless(is_array($document), 500);

        return Inertia::render('legal/Show', [
            'document' => $document,
        ]);
    }
}
