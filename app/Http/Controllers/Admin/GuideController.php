<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use League\CommonMark\Extension\ExternalLink\ExternalLinkExtension;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkExtension;

/**
 * The client onboarding guide, for reference inside the panel. The text is a
 * copy of docs/alta-de-cliente.md of the n8n project: edit it there and copy
 * it again (GuideTest compares them when both projects are on the machine).
 */
class GuideController extends Controller
{
    public const string FILE = 'guias/alta-de-cliente.md';

    /** Addresses the guide is written with; shown as the ones of this installation. */
    private const string PORTAL = 'https://agent.codexpy.com';

    private const string N8N = 'https://agentic.codexpy.com';

    public function __invoke(): Response
    {
        $markdown = (string) file_get_contents(resource_path(self::FILE));
        $markdown = str_replace(
            [self::PORTAL, self::N8N],
            [rtrim((string) config('app.url'), '/'), rtrim((string) config('services.n8n.url'), '/')],
            $markdown,
        );

        // The first heading is the page title; the rest is the document.
        $title = 'Guía de alta de cliente';

        if (preg_match('/\A# (.+)\R/', $markdown, $match) === 1) {
            $title = trim($match[1]);
            $markdown = substr($markdown, strlen($match[0]));
        }

        $html = Str::markdown($markdown, [
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'heading_permalink' => [
                'id_prefix' => '', 'fragment_prefix' => '', 'apply_id_to_heading' => true,
                'insert' => 'none', 'min_heading_level' => 2, 'max_heading_level' => 3,
            ],
            'external_link' => [
                'internal_hosts' => (string) parse_url((string) config('app.url'), PHP_URL_HOST),
                'open_in_new_window' => true,
            ],
        ], [new HeadingPermalinkExtension, new ExternalLinkExtension]);

        preg_match_all('/<h([23]) id="([^"]+)"[^>]*>(.*?)<\/h\1>/s', $html, $headings, PREG_SET_ORDER);

        return Inertia::render('admin/guide', [
            'title' => $title,
            'html' => $html,
            'toc' => array_map(fn (array $h): array => [
                'level' => (int) $h[1],
                'id' => $h[2],
                'title' => html_entity_decode(strip_tags($h[3]), ENT_QUOTES | ENT_HTML5),
            ], $headings),
        ]);
    }
}
