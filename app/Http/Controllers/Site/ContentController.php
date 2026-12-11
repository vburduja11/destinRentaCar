<?php

namespace App\Http\Controllers\Site;

use App\Domain\Agency\InternalLinks;
use App\Domain\Site\Seo\Posts;
use App\Http\Controllers\Controller;
use App\Models\Post;
use Illuminate\Contracts\View\View;

/** SEO phase 2: guides (/guides, /guides/{slug}), content pages (/{slug}) and author bio pages (/authors/{slug}). */
class ContentController extends Controller
{
    public function __construct(private readonly Posts $posts) {}

    public function guides(): View
    {
        return view('site.content.guides', ['guides' => $this->posts->published(Post::GUIDE)]);
    }

    public function guide(string $slug, InternalLinks $links): View
    {
        return $this->show(Post::GUIDE, $slug, $links);
    }

    public function page(string $slug, InternalLinks $links): View
    {
        return $this->show(Post::PAGE, $slug, $links);
    }

    public function author(string $slug): View
    {
        $posts = $this->posts->published()->filter(fn (Post $p) => $p->author?->slug === $slug)->values();
        abort_if($posts->isEmpty(), 404);

        return view('site.content.author', ['author' => $posts->first()->author, 'posts' => $posts]);
    }

    private function show(string $type, string $slug, InternalLinks $links): View
    {
        $post = $this->posts->published($type)->firstWhere('slug', $slug);
        abort_if($post === null, 404);

        return view('site.content.post', [
            'post' => $post,
            'related' => $links->related($post),
        ]);
    }
}
