<?php

namespace App\Services;

use Illuminate\Http\Response;

final class WebsiteBrandingHtml
{
    public function __construct(private readonly WebsiteBranding $branding) {}

    public function render(string $file, bool $isHomepage = false): Response
    {
        $html = file_get_contents($file);
        if ($html === false) abort(404);
        return $this->renderMarkup($html, $file, $isHomepage);
    }

    // Used for vetted, safely-rendered custom informational pages.
    public function renderMarkup(string $html,string $source,bool $isHomepage=false): Response
    {
        $data = $this->branding->live()['settings'];
        $e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $logo = $e($data['logo_url']);
        $favicon = $e($data['favicon_url']);
        $ogImage = $e('https://vertexexam.in' . $data['social_image_url']);

        // Keep SEO tags in server-delivered HTML (bots do not have to execute JavaScript).
        $meta = static function (string $html, string $attribute, string $name, string $value): string {
            $pattern = '~(<meta\s+' . preg_quote($attribute, '~') . '="' . preg_quote($name, '~') . '"\s+content=")[^"]*(")~i';
            return preg_replace_callback($pattern, static fn ($m) => $m[1] . $value . $m[2], $html, 1) ?? $html;
        };
        $html = $meta($html, 'property', 'og:image', $ogImage);
        if ($isHomepage) {
            $html = preg_replace('~<title>.*?</title>~is', '<title>' . $e($data['seo_title']) . '</title>', $html, 1) ?? $html;
            $html = $meta($html, 'name', 'description', $e($data['seo_description']));
            $html = $meta($html, 'property', 'og:title', $e($data['og_title']));
            $html = $meta($html, 'property', 'og:description', $e($data['og_description']));
        }

        // Official asset URL replacements are restricted to known hardcoded legacy paths.
        $html = preg_replace('~(?:\.\./|\./|/)?assets/approved/vertexexam-official-logo\.png~', $logo, $html) ?? $html;
        $html = preg_replace('~(?:\.\./|\./|/)?assets/approved/vertexexam-official-icon\.png~', $favicon, $html) ?? $html;
        $name = $e($data['website_name']);
        $html = str_replace([
            '<span class="brand-name">Vertex<span>Exam</span></span>',
            '<span class="ve-header-brand-name">Vertex<span>Exam</span></span>',
            '<strong>Vertex <span>Exam</span></strong>',
        ], [
            '<span class="brand-name">' . $name . '</span>',
            '<span class="ve-header-brand-name">' . $name . '</span>',
            '<strong>' . $name . '</strong>',
        ], $html);
        $html = preg_replace_callback('~(<p class="ve-footer-desc">).*?(</p>)~us',
            static fn ($m) => $m[1] . $e($data['website_description']) . $m[2], $html) ?? $html;
        $html = preg_replace_callback('~(<div class="ve-footer-brand">.*?</a><p>).*?(</p>)~us',
            static fn ($m) => $m[1] . $e($data['website_tagline']) . $m[2], $html) ?? $html;
        $html = str_replace('</head>', '<meta name="application-name" content="' . $e($data['website_title']) . '"></head>', $html);

        $primary = $data['primary_color'];
        $accent = $data['accent_color'];
        // Palette fields are strictly validated to server-approved hex values.
        $style = '<style id="website-branding-colors">:root{--brand-primary:' . $primary .
            ';--brand-accent:' . $accent . ';--blue:' . $primary . ';--orange:' . $accent .
            '} .btn.orange,.ve-header-orange{background:' . $accent .
            '!important} .navigation a.nav-active,.ve-header-nav .nav-active{color:' . $primary .
            '!important}</style>';
        // Preserve the separately configured social preview image when the logo changes.
        $html = $meta($html, 'property', 'og:image', $ogImage);
        $html = str_replace('</head>', $style . '</head>', $html);
        // CMS modifies only published website content, after the independent brand pass.
        $html = app(WebsiteCmsHtml::class)->apply($html, $source, $isHomepage);
        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'public, max-age=60',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
