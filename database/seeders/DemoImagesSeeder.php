<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * LOCAL ONLY sample photos (user request 2026-12-21, D-198): gives every
 * product a stock photo so the client can see the POS and catalogue with
 * pictures until Brevon supplies its own. Photos and credits are in
 * database/seeders/demo-images (Pexels licence, see CREDITS.md).
 *
 * Only products without a photo get one, so a photo uploaded in the app is
 * never replaced. Safe to run again.
 *
 *   php artisan db:seed --class=DemoImagesSeeder
 */
class DemoImagesSeeder extends Seeder
{
    public const DIRECTORY = __DIR__.'/demo-images';

    public function run(): void
    {
        if (! app()->environment('local')) {
            $this->command?->warn('DemoImagesSeeder skipped: sample photos are only for APP_ENV=local. Upload the real photos in Products instead.');

            return;
        }

        $disk = Storage::disk('public');
        $added = 0;
        Product::query()->whereNull('image_path')->orderBy('id')->each(function (Product $product) use ($disk, &$added) {
            $source = self::DIRECTORY.'/'.$product->sku.'.jpg';
            if (! is_file($source)) {
                return;
            }

            $path = 'products/sample-'.strtolower($product->sku).'.jpg';
            $disk->put($path, (string) file_get_contents($source));
            // A sample photo is not a catalogue change, so no audit entry or price history.
            $product->forceFill(['image_path' => $path])->saveQuietly();
            $added++;
        });

        $this->command?->info("Sample photos added to {$added} products.");
    }
}
