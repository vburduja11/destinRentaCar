<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** SEO phase 2 (Agency area): page overrides, redirects, the 404 log, authors, guides/pages, traffic and Web Vitals. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seo_overrides', function (Blueprint $t) {
            $t->id();
            $t->string('page_key', 120)->unique();   // PublicPages key, e.g. home, car-suv-rental
            $t->string('title', 120)->nullable();
            $t->string('description', 320)->nullable();
            $t->string('og_image', 255)->nullable();
            $t->string('canonical', 255)->nullable();
            $t->boolean('noindex')->default(false);
            $t->string('h1', 160)->nullable();
            $t->text('intro')->nullable();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('redirects', function (Blueprint $t) {
            $t->id();
            $t->string('from_path', 255)->unique();
            $t->string('to_url', 500);
            $t->unsignedSmallInteger('status')->default(301);
            $t->unsignedInteger('hits')->default(0);
            $t->timestamp('last_hit_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('not_found_hits', function (Blueprint $t) {
            $t->id();
            $t->string('path', 255)->unique();
            $t->unsignedInteger('hits')->default(0);
            $t->string('referrer', 500)->nullable();
            $t->timestamp('first_seen_at')->nullable();
            $t->timestamp('last_seen_at')->nullable();
            $t->timestamp('ignored_at')->nullable();
        });

        Schema::create('authors', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->string('slug', 120)->unique();
            $t->string('job_title', 120)->nullable();
            $t->text('bio')->nullable();
            $t->string('photo_path', 255)->nullable();
            $t->json('same_as')->nullable();
            $t->timestamps();
        });

        Schema::create('posts', function (Blueprint $t) {
            $t->id();
            $t->string('type', 16)->default('guide');   // guide | page
            $t->string('title', 160);
            $t->string('slug', 160)->unique();
            $t->string('meta_title', 120)->nullable();
            $t->string('meta_description', 320)->nullable();
            $t->text('answer')->nullable();             // the 40–60 word direct answer at the top
            $t->longText('body')->nullable();           // markdown
            $t->json('faqs')->nullable();               // [{question, answer}]
            $t->foreignId('author_id')->nullable()->constrained('authors')->nullOnDelete();
            $t->string('target_keyword', 160)->nullable();
            $t->timestamp('published_at')->nullable();
            $t->timestamp('content_updated_at')->nullable();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['type', 'published_at']);
        });

        Schema::create('page_views', function (Blueprint $t) {
            $t->id();
            $t->date('day');
            $t->string('path', 255);
            $t->unsignedInteger('views')->default(0);
            $t->unique(['day', 'path']);
        });

        Schema::create('web_vitals', function (Blueprint $t) {
            $t->id();
            $t->date('day');
            $t->string('path', 255);
            $t->string('metric', 8);                    // LCP | CLS | INP
            $t->float('value');
            $t->string('device', 8);                    // mobile | desktop
            $t->index(['day', 'metric']);
        });
    }

    public function down(): void
    {
        foreach (['web_vitals', 'page_views', 'posts', 'authors', 'not_found_hits', 'redirects', 'seo_overrides'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
