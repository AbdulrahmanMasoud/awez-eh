<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Media\Actions\AddImage;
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
 * Drawn photos for the demo properties and craftsmen, so the app and the panel show pictures: a
 * sky, a building and its windows for a property; a portrait and tiled walls for a craftsman, in
 * colours that differ by record. Each goes through AddImage, the path a resident's photo takes:
 * cleaned, then its two sizes made on the `media` queue.
 *
 * Local and testing only. Records that already have photos are left alone, so running it again
 * adds nothing.
 */
final class DemoPhotosSeeder extends Seeder
{
    public const int PHOTOS_PER_PROPERTY = 3;

    public const int WORK_PHOTOS_PER_PROVIDER = 2;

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
