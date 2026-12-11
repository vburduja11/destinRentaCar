<?php

namespace Database\Seeders;

use App\Models\Post;
use Illuminate\Database\Seeder;

/**
 * SEO phase 2: the first three guides from docs/SEO-CONTENT-PLAN.md, as unpublished drafts with no author.
 * Facts that are not in Settings are marked "Needs client approval" for the agency to confirm before publishing.
 * Never overwrites a draft the agency has edited (matched by slug).
 */
class GuideDraftsSeeder extends Seeder
{
    public const DRAFTS = [
        [
            'slug' => 'car-rental-destin-airport-vps',
            'title' => 'Renting a Car at Destin–Fort Walton Beach Airport (VPS)',
            'target_keyword' => 'car rental Destin airport VPS',
            'answer' => 'You can have a rental car waiting at Destin–Fort Walton Beach Airport (VPS). Book online, pay once by card, upload your license and sign the agreement before you fly. When you land, one of our team gives you the keys, so there is no rental counter and no line.',
            'body' => <<<'MD'
## Can I get a rental car at VPS without a counter?

Yes. Choose **Destin–Fort Walton Beach Airport (VPS)** as your pickup place when you [book a car](/book). Your paperwork is done online before you land: you upload each driver's license and sign the rental agreement on your phone. See [how it works](/how-it-works).

## What happens when I land?

One of our team gives you the keys. We email you before your trip with what to do.

> **Needs client approval:** where staff meet renters at VPS and how long after landing (OWNER-QUESTIONS §2).

## How far is VPS from Destin and 30A?

> **Needs client approval:** drive times from VPS to Destin, Miramar Beach and 30A. Use the miles and minutes in Settings › Places only.

## Which cars can I get at the airport?

Every car type we rent can be brought to VPS: see [all cars](/cars). Families often pick a [minivan](/cars/minivan-rental) or an [SUV](/cars/suv-rental).

## Can I return the car at the airport?

Yes, choose VPS as your return place. See [delivery and pickup](/delivery).
MD,
            'faqs' => [
                ['question' => 'Do I need to go to a rental counter at VPS?', 'answer' => 'No. Your paperwork is done online before you land, and one of our team gives you the keys.'],
                ['question' => 'Can I return the car at VPS?', 'answer' => 'Yes. Choose VPS as your return place when you book, or change it in Manage My Booking.'],
            ],
        ],
        [
            'slug' => 'rent-a-convertible-in-destin',
            'title' => 'Renting a Convertible in Destin',
            'target_keyword' => 'rent a convertible Destin',
            'answer' => 'Destin Rent A Car rents a Ford Mustang or a similar sports car in Destin and Miramar Beach. Pick it up free at our office at 80 Seascape Dr, Miramar Beach, or have it brought to the airport. Book online at destinrentacar.com/book and pay once by card.',
            'body' => <<<'MD'
## Is the Mustang a convertible?

> **Needs client approval:** whether the Mustang in the fleet is a convertible (OWNER-QUESTIONS §4). Do not publish this guide until it is confirmed.

## Where can I drive with the top down?

Scenic Highway 30A runs along the beach towns of South Walton, from Dune Allen to Inlet Beach. See [30A](/locations/30a).

## What does it cost?

Prices depend on the dates: see the current "from" price on the [sports car page](/cars/convertible-sports-car-rental), and every fee before you pay when you [book](/book).

## What do I need to rent it?

A valid driver's license, and the minimum age in our [FAQ](/faq). Each driver uploads their license and our team checks it by hand.
MD,
            'faqs' => [
                ['question' => 'Can I get the sports car at the airport?', 'answer' => 'Yes. Choose VPS, ECP or DTS as your pickup place when you book.'],
            ],
        ],
        [
            'slug' => 'destin-to-30a-by-car',
            'title' => 'Destin to 30A by Car: A Beach-Town Guide',
            'target_keyword' => 'Destin to 30A',
            'answer' => '30A is the scenic road along the beach towns of South Walton, east of Destin and Miramar Beach. With a rental car you can reach Seaside, Grayton Beach, WaterColor and Rosemary Beach. Destin Rent A Car delivers cars to homes and rentals on 30A, or you pick up free at our Miramar Beach office.',
            'body' => <<<'MD'
## What is 30A?

County Road 30A runs along the Gulf through the beach towns of South Walton: Santa Rosa Beach, Grayton Beach, WaterColor, Seaside, Rosemary Beach and Inlet Beach. See our [30A page](/locations/30a).

## How long is the drive from Destin to 30A?

> **Needs client approval:** drive times from our office to Seaside and Rosemary Beach (Settings › Places).

## Can you deliver a car to my 30A rental?

Yes. We bring cars to hotels, homes and vacation rentals on 30A. See [delivery and pickup](/delivery).

## Is a golf cart a good way to get around 30A?

Many visitors use a [golf cart](/cars/golf-cart-rental) for short trips.

> **Needs client approval:** where golf carts may be driven in Walton County (Business details › Golf cart street rules).
MD,
            'faqs' => [
                ['question' => 'Do you deliver rental cars to 30A?', 'answer' => 'Yes, to hotels, homes and vacation rentals along 30A.'],
            ],
        ],
    ];

    public function run(): void
    {
        foreach (self::DRAFTS as $draft) {
            if (Post::query()->where('slug', $draft['slug'])->exists()) {
                continue;
            }
            Post::query()->create($draft + ['type' => Post::GUIDE, 'published_at' => null, 'author_id' => null]);
        }
    }
}
