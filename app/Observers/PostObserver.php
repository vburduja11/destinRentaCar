<?php

namespace App\Observers;

use App\Domain\Agency\IndexNow;
use App\Domain\Site\Seo\Posts;
use App\Jobs\PingIndexNow;
use App\Models\Post;

/** A guide or page that is published, changed while published, or taken down goes to IndexNow (with its lists). */
class PostObserver
{
    public function saved(Post $post): void
    {
        app(Posts::class)->flush();
        $becamePublic = $post->isPublished() && ($post->wasChanged('published_at') || $post->wasRecentlyCreated);
        $changedWhilePublic = $post->isPublished() && $post->wasChanged(['title', 'slug', 'body', 'answer', 'faqs', 'meta_title', 'meta_description', 'content_updated_at']);
        $unpublished = $post->wasChanged('published_at') && ! $post->isPublished() && $post->getOriginal('published_at') !== null;
        if (! ($becamePublic || $changedWhilePublic || $unpublished) || ! app(IndexNow::class)->enabled()) {
            return;
        }
        $urls = [$post->url(), url('/sitemap.xml'), url('/llms-full.txt')];
        if ($post->type === Post::GUIDE) {
            $urls[] = route('guides.index');
        }
        PingIndexNow::dispatch($urls)->afterCommit();
    }

    public function deleted(Post $post): void
    {
        app(Posts::class)->flush();
        if ($post->isPublished() && app(IndexNow::class)->enabled()) {
            PingIndexNow::dispatch([$post->url()])->afterCommit();
        }
    }
}
