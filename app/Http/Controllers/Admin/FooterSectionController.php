<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FooterPage;
use App\Services\FooterPageService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FooterSectionController extends Controller
{
    public function index(Request $request, FooterPageService $footerPageService): View
    {
        $pages = $footerPageService->adminPages();
        $selectedPage = null;

        if ($request->filled('page')) {
            $selectedPage = $pages->firstWhere('slug', (string) $request->query('page'));
        }

        if (! $selectedPage && ! $request->boolean('create')) {
            $selectedPage = $pages->first();
        }

        return view('admin.footer-section.index', [
            'pages' => $pages,
            'selectedPage' => $selectedPage,
            'creatingNew' => $request->boolean('create'),
            'publicUrlResolver' => fn (FooterPage $page) => $footerPageService->resolvePublicUrl($page),
        ]);
    }

    public function store(Request $request, FooterPageService $footerPageService): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'nav_label' => ['required', 'string', 'max:120'],
            'footer_section' => ['required', Rule::in(['support', 'legal'])],
            'html_content' => ['required', 'string'],
            'show_in_footer' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $page = FooterPage::query()->create([
            'key' => null,
            'title' => trim((string) $data['title']),
            'slug' => filled($data['slug'] ?? null)
                ? $footerPageService->uniqueSlug(trim((string) $data['slug']))
                : $footerPageService->uniqueSlug(trim((string) $data['title'])),
            'nav_label' => trim((string) $data['nav_label']),
            'footer_section' => $data['footer_section'],
            'html_content' => $data['html_content'],
            'is_active' => $request->boolean('is_active', true),
            'show_in_footer' => $request->boolean('show_in_footer', true),
            'is_system' => false,
            'sort_order' => (int) ($data['sort_order'] ?? 100),
        ]);

        return redirect()
            ->route('admin.footer-section.index', ['page' => $page->slug])
            ->with('status', 'New footer sub-screen created.');
    }

    public function update(Request $request, FooterPage $footerPage, FooterPageService $footerPageService): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'nav_label' => ['required', 'string', 'max:120'],
            'footer_section' => ['required', Rule::in(['support', 'legal'])],
            'html_content' => ['required', 'string'],
            'show_in_footer' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $footerPage->update([
            'title' => trim((string) $data['title']),
            'slug' => $footerPage->is_system
                ? $footerPage->slug
                : (
                    filled($data['slug'] ?? null)
                        ? $footerPageService->uniqueSlug(trim((string) $data['slug']), $footerPage->id)
                        : $footerPageService->uniqueSlug(trim((string) $data['title']), $footerPage->id)
                ),
            'nav_label' => trim((string) $data['nav_label']),
            'footer_section' => $data['footer_section'],
            'html_content' => $data['html_content'],
            'is_active' => $footerPage->is_system ? true : $request->boolean('is_active', true),
            'show_in_footer' => $request->boolean('show_in_footer', true),
            'sort_order' => (int) ($data['sort_order'] ?? $footerPage->sort_order ?? 100),
        ]);

        return redirect()
            ->route('admin.footer-section.index', ['page' => $footerPage->fresh()->slug])
            ->with('status', 'Footer sub-screen updated.');
    }

    public function destroy(FooterPage $footerPage): RedirectResponse
    {
        abort_if($footerPage->is_system, 403);

        $footerPage->delete();

        return redirect()
            ->route('admin.footer-section.index')
            ->with('status', 'Footer sub-screen removed.');
    }
}
