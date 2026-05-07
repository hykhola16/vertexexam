<?php

namespace App\Http\Controllers;

use App\Models\FooterPage;
use App\Services\FooterPageService;
use Illuminate\Contracts\View\View;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class LegalPageController extends Controller
{
    public function terms(FooterPageService $footerPageService): View
    {
        return $this->renderPage(
            $footerPageService->defaultPage('terms_and_conditions'),
            'Terms & Conditions'
        );
    }

    public function privacy(FooterPageService $footerPageService): View
    {
        return $this->renderPage(
            $footerPageService->defaultPage('privacy_policy'),
            'Privacy Policy'
        );
    }

    public function contact(FooterPageService $footerPageService): View
    {
        return $this->renderPage(
            $footerPageService->defaultPage('contact_us'),
            'Contact Us'
        );
    }

    public function faq(FooterPageService $footerPageService): View
    {
        return $this->renderPage(
            $footerPageService->defaultPage('faq'),
            'FAQ'
        );
    }

    public function refund(FooterPageService $footerPageService): View
    {
        return $this->renderPage(
            $footerPageService->defaultPage('refund_and_cancellation'),
            'Refund and Cancellation'
        );
    }

    public function show(FooterPage $footerPage): View
    {
        abort_unless($footerPage->is_active, 404);

        return $this->renderPage($footerPage, $footerPage->title);
    }

    protected function renderPage(?FooterPage $footerPage, string $fallbackTitle): View
    {
        if (! $footerPage) {
            throw new NotFoundHttpException();
        }

        return view('legal.show', [
            'footerPage' => $footerPage,
            'pageTitle' => $footerPage->title ?: $fallbackTitle,
        ]);
    }
}
