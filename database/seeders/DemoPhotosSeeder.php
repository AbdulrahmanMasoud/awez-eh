<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Marketplace\Enums\UsedItemCategory;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Media\Actions\AddImage;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Models\PlaceClaim;
use App\Domains\RealEstate\Enums\PropertyType;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Services\Models\Provider;
use GdImage;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use LogicException;
use Spatie\MediaLibrary\HasMedia;

/**
 * Drawn photos for the demo properties, craftsmen, places and used items, so the app and the panel show
 * pictures: a sky, a building and its windows for a property; a portrait and tiled walls for a
 * craftsman; a logo and a shop front with its awning for a place; a sheet of paper as the proof
 * of a waiting claim; a thing on a table against a wall for a used item, coloured by its
 * category. Colours differ by record. Each goes through AddImage, the path a resident's photo takes:
 * cleaned, then its two sizes made on the `media` queue.
 *
 * Local and testing only. Records that already have photos are left alone, so running it again
 * adds nothing.
 */
final class DemoPhotosSeeder extends Seeder
{
    public const int PHOTOS_PER_PROPERTY = 3;

    public const int WORK_PHOTOS_PER_PROVIDER = 2;

    public const int PHOTOS_PER_PLACE = 2;

    public const int PHOTOS_PER_USED_ITEM = 2;

    private const int AWNING_STRIPES = 12;

    /** Awning and logo colours, one picked per place. */
    private const array AWNINGS = [[11, 107, 55], [194, 65, 12], [58, 74, 140], [150, 40, 60], [20, 110, 130], [200, 150, 30]];

    private const int PORTRAIT_SIZE = 800;

    /** Sides of a wall tile in pixels, one picked per photo. */
    private const array TILE_SIZES = [100, 160, 200];

    private const int WIDTH = 1600;

    private const int HEIGHT = 1200;

    private const int JPEG_QUALITY = 85;

    private const int FLOORS = 4;

    private const int WINDOWS_PER_FLOOR = 5;

    /** Façade colours, one picked per photo. */
    private const array FACADES = [[214, 196, 168], [196, 160, 120], [232, 220, 200], [180, 186, 190], [210, 180, 150]];

    public function run(AddImage $addImage): void
    {
        if (! App::environment(DemoContentSeeder::ENVIRONMENTS)) {
            throw new LogicException('Demo photos are made up: they are seeded in local and testing only.');
        }

        Property::query()->whereDoesntHave('media')->orderBy('id')->each(function (Property $property) use ($addImage): void {
            foreach (range(1, self::PHOTOS_PER_PROPERTY) as $shot) {
                $this->add($addImage, $property, Property::PHOTOS, $this->draw($property, $shot));
            }
        });

        // A place's logo, its cover and photos of its front: a sign, an awning, a door and a window.
        Place::query()->whereDoesntHave('media')->orderBy('id')->each(function (Place $place) use ($addImage): void {
            $this->add($addImage, $place, Place::LOGO, $this->drawLogo($place));
            $this->add($addImage, $place, Place::COVER, $this->drawShopFront($place, 0));

            foreach (range(1, self::PHOTOS_PER_PLACE) as $shot) {
                $this->add($addImage, $place, Place::PHOTOS, $this->drawShopFront($place, $shot));
            }
        });

        // The proof behind a waiting claim: a commercial register, as a sheet of ruled paper.
        PlaceClaim::query()->whereDoesntHave('media')->orderBy('id')->each(function (PlaceClaim $claim) use ($addImage): void {
            $this->add($addImage, $claim, PlaceClaim::PROOF, $this->drawRegister($claim));
        });

        // A used item: the thing itself on a table, from two sides.
        UsedItem::query()->whereDoesntHave('media')->orderBy('id')->each(function (UsedItem $item) use ($addImage): void {
            foreach (range(1, self::PHOTOS_PER_USED_ITEM) as $shot) {
                $this->add($addImage, $item, UsedItem::PHOTOS, $this->drawItem($item, $shot));
            }
        });

        // A craftsman's picture and photos of their work: a face on a coloured disc, and tiled walls.
        Provider::query()->whereDoesntHave('media')->orderBy('id')->each(function (Provider $provider) use ($addImage): void {
            $this->add($addImage, $provider, Provider::AVATAR, $this->drawPortrait($provider));

            foreach (range(1, self::WORK_PHOTOS_PER_PROVIDER) as $shot) {
                $this->add($addImage, $provider, Provider::WORK, $this->drawWork($provider, $shot));
            }
        });
    }

    private function add(AddImage $addImage, HasMedia $model, string $collection, string $path): void
    {
        try {
            $addImage->handle($model, $collection, $path);
        } finally {
            File::delete($path);
        }
    }

    private function drawItem(UsedItem $item, int $shot): string
    {
        $image = imagecreatetruecolor(self::WIDTH, self::HEIGHT) ?: throw new LogicException('GD could not make an image.');
        $seed = crc32($item->id.$shot);
        [$wallRed, $wallGreen, $wallBlue] = self::FACADES[$seed % count(self::FACADES)];
        // One colour per category, so a list of items reads at a glance.
        [$red, $green, $blue] = self::AWNINGS[(int) array_search($item->category, UsedItemCategory::cases(), true) % count(self::AWNINGS)];
        $table = (int) (self::HEIGHT * 0.72);
        $left = 420 + $seed % 160;
        $right = self::WIDTH - 420 - ($seed >> 4) % 160;
        $top = 330 + ($seed >> 8) % 120;

        // A wall, a wooden table, and the thing on it: a box with a lighter front panel and two feet.
        imagefilledrectangle($image, 0, 0, self::WIDTH, $table, $this->colour($image, $wallRed + 20, $wallGreen + 20, $wallBlue + 20));
        imagefilledrectangle($image, 0, $table, self::WIDTH, self::HEIGHT, $this->colour($image, 150, 110, 70));
        imagefilledrectangle($image, 0, $table, self::WIDTH, $table + 18, $this->colour($image, 120, 85, 50));
        imagefilledrectangle($image, $left, $top, $right, $table - 30, $this->colour($image, $red, $green, $blue));
        imagefilledrectangle($image, $left + 50, $top + 50, $right - 50, $table - 140, $this->colour($image, $red + 60, $green + 60, $blue + 60));
        imagefilledellipse($image, $right - 110, $table - 85, 60, 60, $this->colour($image, 240, 240, 235));
        imagefilledrectangle($image, $left + 30, $table - 30, $left + 90, $table, $this->colour($image, 60, 60, 60));
        imagefilledrectangle($image, $right - 90, $table - 30, $right - 30, $table, $this->colour($image, 60, 60, 60));

        return $this->save($image, 'demo-item');
    }

    private function drawLogo(Place $place): string
    {
        $size = self::PORTRAIT_SIZE;
        $image = imagecreatetruecolor($size, $size) ?: throw new LogicException('GD could not make an image.');
        $seed = crc32($place->id);
        [$red, $green, $blue] = self::AWNINGS[$seed % count(self::AWNINGS)];
        $half = intdiv($size, 2);

        imagefilledrectangle($image, 0, 0, $size, $size, $this->colour($image, 245, 247, 244));
        // A disc in the place's colour with a white shop inside: a roof and a door.
        imagefilledellipse($image, $half, $half, (int) ($size * 0.86), (int) ($size * 0.86), $this->colour($image, $red, $green, $blue));
        imagefilledpolygon($image, [(int) ($size * 0.26), (int) ($size * 0.46), $half, (int) ($size * 0.24), (int) ($size * 0.74), (int) ($size * 0.46)], $this->colour($image, 255, 255, 255));
        imagefilledrectangle($image, (int) ($size * 0.32), (int) ($size * 0.46), (int) ($size * 0.68), (int) ($size * 0.74), $this->colour($image, 255, 255, 255));
        imagefilledrectangle($image, (int) ($size * 0.45), (int) ($size * 0.56), (int) ($size * 0.55), (int) ($size * 0.74), $this->colour($image, $red, $green, $blue));

        return $this->save($image, 'demo-logo');
    }

    private function drawShopFront(Place $place, int $shot): string
    {
        $image = imagecreatetruecolor(self::WIDTH, self::HEIGHT) ?: throw new LogicException('GD could not make an image.');
        $seed = crc32($place->id.$shot);
        [$wallRed, $wallGreen, $wallBlue] = self::FACADES[$seed % count(self::FACADES)];
        [$red, $green, $blue] = self::AWNINGS[crc32($place->id) % count(self::AWNINGS)];
        $ground = (int) (self::HEIGHT * 0.86);

        $this->sky($image, $seed);
        imagefilledrectangle($image, 120, 180, self::WIDTH - 120, $ground, $this->colour($image, $wallRed, $wallGreen, $wallBlue));
        // The sign board, then the awning in stripes of the place's colour.
        imagefilledrectangle($image, 220, 230, self::WIDTH - 220, 380, $this->colour($image, $red - 30, $green - 30, $blue - 30));
        imagefilledrectangle($image, 300, 280, self::WIDTH - 300 - $seed % 300, 330, $this->colour($image, 255, 255, 255));

        foreach (range(0, self::AWNING_STRIPES - 1) as $stripe) {
            $width = (int) ((self::WIDTH - 360) / self::AWNING_STRIPES);
            $x = 180 + $stripe * $width;
            $colour = $stripe % 2 === 0 ? $this->colour($image, $red, $green, $blue) : $this->colour($image, 250, 250, 245);
            imagefilledrectangle($image, $x, 420, $x + $width, 520, $colour);
        }

        // A wide window with shelves, and the door beside it.
        imagefilledrectangle($image, 240, 600, (int) (self::WIDTH * 0.6), $ground - 60, $this->colour($image, 190, 215, 225));

        foreach ([680, 780, 880] as $shelf) {
            imagefilledrectangle($image, 240, $shelf, (int) (self::WIDTH * 0.6), $shelf + 10, $this->colour($image, 150, 130, 100));
        }

        imagefilledrectangle($image, (int) (self::WIDTH * 0.68), 580, (int) (self::WIDTH * 0.82), $ground, $this->colour($image, 90, 60, 40));

        return $this->save($image, 'demo-shop');
    }

    private function drawRegister(PlaceClaim $claim): string
    {
        $image = imagecreatetruecolor(self::HEIGHT, self::WIDTH) ?: throw new LogicException('GD could not make an image.');
        $seed = crc32($claim->id);

        imagefilledrectangle($image, 0, 0, self::HEIGHT, self::WIDTH, $this->colour($image, 250, 248, 240));
        imagefilledrectangle($image, 100, 100, self::HEIGHT - 100, 220, $this->colour($image, 11, 107, 55));

        // Ruled lines of different lengths, and a round stamp.
        foreach (range(0, 14) as $line) {
            $y = 320 + $line * 70;
            imagefilledrectangle($image, 140, $y, self::HEIGHT - 140 - ($seed >> $line) % 400, $y + 14, $this->colour($image, 120, 120, 125));
        }

        imagefilledellipse($image, self::HEIGHT - 300, self::WIDTH - 260, 220, 220, $this->colour($image, 60, 80, 150));
        imagefilledellipse($image, self::HEIGHT - 300, self::WIDTH - 260, 170, 170, $this->colour($image, 250, 248, 240));

        return $this->save($image, 'demo-register');
    }

    private function drawPortrait(Provider $provider): string
    {
        $size = self::PORTRAIT_SIZE;
        $image = imagecreatetruecolor($size, $size) ?: throw new LogicException('GD could not make an image.');
        $seed = crc32($provider->id);
        [$red, $green, $blue] = self::FACADES[$seed % count(self::FACADES)];
        $half = intdiv($size, 2);

        imagefilledrectangle($image, 0, 0, $size, $size, $this->colour($image, $red - 60, $green - 30, $blue));
        // Shoulders, a head, and a hard hat in the brand's yellow.
        imagefilledellipse($image, $half, $size, (int) ($size * 0.9), (int) ($size * 0.7), $this->colour($image, 11, 107, 55));
        imagefilledellipse($image, $half, (int) ($size * 0.45), (int) ($size * 0.36), (int) ($size * 0.42), $this->colour($image, 224, 172, 105 + $seed % 40));
        imagefilledarc($image, $half, (int) ($size * 0.34), (int) ($size * 0.42), (int) ($size * 0.36), 180, 360, $this->colour($image, 255, 201, 60), IMG_ARC_PIE);

        return $this->save($image, 'demo-portrait');
    }

    private function drawWork(Provider $provider, int $shot): string
    {
        $image = imagecreatetruecolor(self::WIDTH, self::HEIGHT) ?: throw new LogicException('GD could not make an image.');
        $seed = crc32($provider->id.$shot);
        [$red, $green, $blue] = self::FACADES[$seed % count(self::FACADES)];
        $tile = self::TILE_SIZES[$seed % count(self::TILE_SIZES)];

        imagefilledrectangle($image, 0, 0, self::WIDTH, self::HEIGHT, $this->colour($image, 235, 235, 230));

        // A tiled wall: every other tile a shade darker, with the grout showing between.
        for ($y = 0; $y < self::HEIGHT; $y += $tile) {
            for ($x = 0; $x < self::WIDTH; $x += $tile) {
                $shade = (intdiv($x, $tile) + intdiv($y, $tile)) % 2 === 0 ? 0 : 25;
                imagefilledrectangle($image, $x + 4, $y + 4, $x + $tile - 4, $y + $tile - 4, $this->colour($image, $red - $shade, $green - $shade, $blue - $shade));
            }
        }

        // A pipe and a tap, so it reads as a job done.
        imagefilledrectangle($image, 0, (int) (self::HEIGHT * 0.7), self::WIDTH, (int) (self::HEIGHT * 0.7) + 40, $this->colour($image, 150, 155, 160));
        imagefilledellipse($image, (int) (self::WIDTH * 0.3) + $seed % 400, (int) (self::HEIGHT * 0.7) + 20, 110, 110, $this->colour($image, 190, 195, 200));

        return $this->save($image, 'demo-work');
    }

    private function save(GdImage $image, string $prefix): string
    {
        $path = sys_get_temp_dir().'/'.$prefix.'-'.Str::uuid()->toString().'.jpg';
        imagejpeg($image, $path, self::JPEG_QUALITY);

        return $path;
    }

    private function draw(Property $property, int $shot): string
    {
        $image = imagecreatetruecolor(self::WIDTH, self::HEIGHT) ?: throw new LogicException('GD could not make an image.');
        $seed = crc32($property->id.$shot);

        $this->sky($image, $seed);
        $this->building($image, $seed, $property->type);

        return $this->save($image, 'demo-photo');
    }

    private function sky(GdImage $image, int $seed): void
    {
        $evening = $seed % 3 === 0;

        foreach (range(0, self::HEIGHT - 1) as $y) {
            $share = $y / self::HEIGHT;
            $colour = $evening
                ? $this->colour($image, (int) (250 - 60 * $share), (int) (170 + 40 * $share), (int) (120 + 90 * $share))
                : $this->colour($image, (int) (120 + 80 * $share), (int) (170 + 50 * $share), (int) (235 - 10 * $share));
            imageline($image, 0, $y, self::WIDTH, $y, $colour);
        }

        // The ground: sand, as Sadat City's edges are.
        imagefilledrectangle($image, 0, (int) (self::HEIGHT * 0.82), self::WIDTH, self::HEIGHT, $this->colour($image, 205, 185, 150));
    }

    private function building(GdImage $image, int $seed, PropertyType $type): void
    {
        [$red, $green, $blue] = self::FACADES[$seed % count(self::FACADES)];
        $floors = in_array($type, [PropertyType::Villa, PropertyType::House, PropertyType::Shop], true) ? 2 : self::FLOORS;
        $left = 250 + $seed % 200;
        $right = self::WIDTH - 250 - $seed % 150;
        $ground = (int) (self::HEIGHT * 0.82);
        $floorHeight = 150;
        $top = $ground - $floors * $floorHeight;

        imagefilledrectangle($image, $left, $top, $right, $ground, $this->colour($image, $red, $green, $blue));
        imagefilledrectangle($image, $left - 20, $top - 25, $right + 20, $top, $this->colour($image, $red - 40, $green - 40, $blue - 40));

        $windowWidth = (int) (($right - $left) / (self::WINDOWS_PER_FLOOR * 2 + 1));

        foreach (range(0, $floors - 1) as $floor) {
            foreach (range(0, self::WINDOWS_PER_FLOOR - 1) as $window) {
                $x = $left + $windowWidth * (2 * $window + 1);
                $y = $top + $floor * $floorHeight + 40;
                imagefilledrectangle($image, $x, $y, $x + $windowWidth, $y + 70, $this->colour($image, 70, 95, 120));
            }
        }

        // The door, on the ground floor's middle.
        $door = (int) (($left + $right) / 2);
        imagefilledrectangle($image, $door - 45, $ground - 120, $door + 45, $ground, $this->colour($image, 90, 60, 40));
    }

    private function colour(GdImage $image, int $red, int $green, int $blue): int
    {
        $clamp = fn (int $value): int => max(0, min(255, $value));

        return imagecolorallocate($image, $clamp($red), $clamp($green), $clamp($blue)) ?: 0;
    }
}
