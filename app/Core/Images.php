<?php

declare(strict_types=1);

namespace Hub\Core;

/**
 * Saves uploaded photos. Every photo is redrawn and saved as a new JPEG, which drops
 * hidden data (such as GPS location) and anything that is not really an image.
 */
final class Images
{
    private const MAX_PIXELS = 50_000_000;

    /** Turns PHP's awkward multi-file array into a list, without empty slots. */
    public static function uploaded(string $field): array
    {
        $files = $_FILES[$field] ?? null;
        if ($files === null) {
            return [];
        }
        $list = [];
        foreach ((array) $files['error'] as $i => $error) {
            if ($error !== UPLOAD_ERR_NO_FILE) {
                $list[] = ['error' => $error, 'path' => ((array) $files['tmp_name'])[$i]];
            }
        }
        return $list;
    }

    /** Returns the file name to store. A smaller copy is saved next to it, see thumb(). */
    public static function save(array $file): string
    {
        if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw new RuleError(t('That photo is too big. Choose one under 12 MB.'));
        }
        if ($file['error'] !== UPLOAD_ERR_OK) {
            throw new RuleError(t('The photo did not upload fully. Try again.'));
        }
        return self::saveFrom($file['path']);
    }

    public static function saveFrom(string $path): string
    {
        $info = @getimagesize($path);
        $readers = [IMAGETYPE_JPEG => 'imagecreatefromjpeg', IMAGETYPE_PNG => 'imagecreatefrompng', IMAGETYPE_WEBP => 'imagecreatefromwebp'];
        if (!$info || !isset($readers[$info[2]])) {
            throw new RuleError(t('Use a JPG, PNG or WebP photo.'));
        }
        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            throw new RuleError(t('That photo is too big. Choose one under 50 megapixels.'));
        }
        ini_set('memory_limit', '512M');
        $image = @$readers[$info[2]]($path);
        if (!$image) {
            throw new RuleError(t('That photo could not be read. Try another one.'));
        }
        if ($info[2] === IMAGETYPE_JPEG) {
            $turn = match (@exif_read_data($path)['Orientation'] ?? 1) {
                3 => 180, 6 => -90, 8 => 90, default => 0,
            };
            $image = $turn ? imagerotate($image, $turn, 0) : $image;
        }
        $name = bin2hex(random_bytes(12)) . '.jpg';
        self::write($image, 1600, $name);
        self::write($image, 640, self::thumb($name));
        return $name;
    }

    public static function thumb(string $name): string
    {
        return substr($name, 0, -4) . '-s.jpg';
    }

    public static function delete(string $name): void
    {
        foreach ([$name, self::thumb($name)] as $file) {
            @unlink(ROOT . '/public/uploads/' . basename($file));
        }
    }

    private static function write(\GdImage $image, int $maxSide, string $name): void
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, $maxSide / max($width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));
        $copy = imagecreatetruecolor($newWidth, $newHeight);
        imagefill($copy, 0, 0, imagecolorallocate($copy, 255, 255, 255));
        imagecopyresampled($copy, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
        if (!imagejpeg($copy, ROOT . '/public/uploads/' . $name, 82)) {
            throw new \RuntimeException('Could not write to public/uploads');
        }
    }
}
