<?php

namespace App\Services;

use App\Core\Database;
use DomainException;

final class Website
{
    public const SECTIONS = ['home' => 'Hero & logo', 'services' => 'Services', 'blog' => 'Blog'];
    public const LOGO = '/assets/img/logo-ambasa-liner.png';

    public static function logo(): string
    {
        static $path;
        return $path ??= setting('website_logo_path', self::LOGO);
    }

    public static function saveLogo(?array $file, bool $restore): void
    {
        $previous = setting('website_logo_path',self::LOGO);
        $upload = self::upload($file,true);
        if (!$upload && !$restore) throw new DomainException('Choose a website logo first.');
        try {
            set_setting('website_logo_path',$upload ?? self::LOGO);
        } catch (\Throwable $error) {
            if ($upload) self::removeImage($upload);
            throw $error;
        }
        if ($previous !== self::LOGO) self::removeImage($previous);
    }

    public const HERO = '/assets/img/bus-hero.jpg';

    public static function find(string $kind, int $id, bool $public = true): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM website_content WHERE kind=? AND id=?'
            . ($public ? ' AND published_at IS NOT NULL' : ''));
        $stmt->execute([$kind, $id]);
        return $stmt->fetch() ?: null;
    }

    public static function entries(string $kind, bool $public = true, int $limit = 0): array
    {
        $stmt = Database::connection()->prepare('SELECT id, kind, title, image_path, price, published_at,
            IF(kind="blog", LEFT(body, 180), body) AS summary FROM website_content WHERE kind=?'
            . ($public ? ' AND published_at IS NOT NULL ORDER BY published_at DESC, id DESC' : ' ORDER BY updated_at DESC, id DESC')
            . ($limit ? ' LIMIT ' . $limit : ''));
        $stmt->execute([$kind]);
        return $stmt->fetchAll();
    }

    public static function save(string $kind, ?array $current, array $data, ?array $file): void
    {
        $title = trim((string) ($data['title'] ?? ''));
        $body = trim((string) ($data['body'] ?? ''));
        $max = ['home' => 500, 'services' => 1000, 'blog' => 50000][$kind];
        if ($title === '' || mb_strlen($title) > 150 || $body === '' || mb_strlen($body) > $max) {
            throw new DomainException("Enter a title up to 150 characters and text up to $max characters.");
        }
        $price = $kind === 'services' ? trim((string) ($data['price'] ?? '')) : null;
        if ($price !== null && !preg_match('/^\d{1,8}(\.\d{1,2})?$/D', $price)) {
            throw new DomainException('Enter a non-negative KES price with up to two decimal places.');
        }
        $published = $kind === 'home' || isset($data['published']);
        $image = isset($data['remove_image']) ? null : ($current['image_path'] ?? null);
        $upload = self::upload($file);
        $values = [$title, $body, $price, $upload ?? $image, (int) $published];
        try {
            $db = Database::connection();
            if ($current) {
                $db->prepare('UPDATE website_content SET title=?, body=?, price=?, image_path=?,
                    published_at=IF(?,COALESCE(published_at,NOW()),NULL) WHERE id=? AND kind=?')
                    ->execute([...$values, $current['id'], $kind]);
            } else {
                $db->prepare('INSERT INTO website_content (title,body,price,image_path,published_at,kind)
                    VALUES (?,?,?,?,IF(?,NOW(),NULL),?)')->execute([...$values, $kind]);
            }
        } catch (\Throwable $error) {
            if ($upload) self::removeImage($upload);
            throw $error;
        }
        if (!empty($current['image_path']) && $current['image_path'] !== ($upload ?? $image)) {
            self::removeImage($current['image_path']);
        }
    }

    public static function delete(array $entry): void
    {
        if ($entry['kind'] === 'home') throw new DomainException('The homepage cannot be deleted.');
        Database::connection()->prepare('DELETE FROM website_content WHERE id=? AND kind=?')
            ->execute([$entry['id'], $entry['kind']]);
        if ($entry['image_path']) self::removeImage($entry['image_path']);
    }

    private static function removeImage(string $path): void
    {
        if (preg_match('~^/uploads/website/[a-f0-9]{32}\.(?:jpg|png)$~D', $path)) {
            @unlink(BASE_PATH . '/public' . $path);
        }
    }

    private static function upload(?array $file, bool $logo=false): ?string
    {
        if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) return null;
        if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 5 * 1024 * 1024 || !is_uploaded_file($file['tmp_name'])) {
            throw new DomainException('Choose an image up to 5 MB within the server upload limit.');
        }
        $info = @getimagesize($file['tmp_name']);
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)
            || $info[0] * $info[1] > 16000000 || !function_exists('imagecreatefromstring')) {
            throw new DomainException('Use a JPEG, PNG or WebP photo up to 16 megapixels. Image processing requires PHP GD.');
        }
        $source = @imagecreatefromstring(file_get_contents($file['tmp_name']));
        if (!$source) throw new DomainException('Unable to read this image.');
        $scale = min(1, ($logo ? 960 : 1920) / max($info[0], $info[1]));
        $w = max(1, (int) round($info[0] * $scale));
        $h = max(1, (int) round($info[1] * $scale));
        $photo = imagecreatetruecolor($w, $h);
        if ($logo) {
            imagealphablending($photo,false);
            imagesavealpha($photo,true);
        } else {
            imagefill($photo, 0, 0, imagecolorallocate($photo, 255, 255, 255));
        }
        imagecopyresampled($photo, $source, 0, 0, 0, 0, $w, $h, $info[0], $info[1]);
        $path = '/uploads/website/' . bin2hex(random_bytes(16)) . ($logo ? '.png' : '.jpg');
        $dest = BASE_PATH . '/public' . $path;
        $dir = dirname($dest);
        if ((!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) || !($logo ? @imagepng($photo,$dest) : @imagejpeg($photo, $dest, 85))) {
            @unlink($dest);
            throw new DomainException('Could not save the image. Check the website upload directory.');
        }
        return $path;
    }
}
