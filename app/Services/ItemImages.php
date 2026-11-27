<?php
namespace App\Services;

use App\Core\DB;
use App\Core\HttpException;

/**
 * One picture per item, stored in item_images as base64 (no writable disk needed).
 * The item page resizes the picture in the browser (max 480 px, WebP / JPEG) before it is sent, so rows stay small.
 */
class ItemImages
{
    public const MIMES = ['image/webp' => 'webp', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif'];
    public const MAX_BYTES = 400 * 1024;
    /** Folder with the pictures bundled with the sample catalogs: <dir>/<kind>/<file>.webp + map.json (item name => file). */
    public const SAMPLE_DIR = BASE_PATH . '/database/sample-images';

    /** Save from a data: URL ("data:image/webp;base64,...") or raw bytes + mime. */
    public static function saveDataUrl(int $itemId, string $dataUrl): void
    {
        if (!preg_match('#^data:(image/[a-z]+);base64,([A-Za-z0-9+/=\s]+)$#', trim($dataUrl), $m)) throw HttpException::bad('The picture could not be read. Choose a JPG, PNG or WebP image.');
        $bytes = base64_decode(preg_replace('/\s+/', '', $m[2]), true);
        if ($bytes === false) throw HttpException::bad('The picture could not be read.');
        self::save($itemId, $bytes, $m[1]);
    }

    public static function save(int $itemId, string $bytes, string $mime): void
    {
        if (!DB::value('SELECT id FROM items WHERE id = ?', [$itemId])) throw HttpException::notFound('Item');
        $mime = strtolower($mime);
        if (!isset(self::MIMES[$mime])) throw HttpException::bad('Pictures must be JPG, PNG, WebP or GIF.');
        if (strlen($bytes) > self::MAX_BYTES) throw HttpException::bad('The picture is too large (max 400 KB after resizing).');
        $info = @getimagesizefromstring($bytes);
        if (!$info || ($info['mime'] ?? '') !== $mime) throw HttpException::bad('The file is not a valid ' . strtoupper(self::MIMES[$mime]) . ' picture.');
        DB::run('INSERT INTO item_images (item_id, mime, data, updated_at) VALUES (?, ?, ?, ?)
                 ON CONFLICT (item_id) DO UPDATE SET mime = EXCLUDED.mime, data = EXCLUDED.data, updated_at = EXCLUDED.updated_at',
            [$itemId, $mime, base64_encode($bytes), now()]);
        Audit::log('picture', 'item', $itemId);
    }

    public static function delete(int $itemId): void
    {
        DB::run('DELETE FROM item_images WHERE item_id = ?', [$itemId]);
        Audit::log('remove_picture', 'item', $itemId);
    }

    /** ['mime' => ..., 'bytes' => ..., 'updated_at' => ...] or null. */
    public static function get(int $itemId): ?array
    {
        $r = DB::one('SELECT mime, data, updated_at FROM item_images WHERE item_id = ?', [$itemId]);
        return $r ? ['mime' => $r['mime'], 'bytes' => base64_decode($r['data']), 'updated_at' => $r['updated_at']] : null;
    }

    /** item id => version string (changes when the picture changes), for cache-busting URLs. */
    public static function versions(): array
    {
        if (!DB::tableExists('item_images')) return [];
        $out = [];
        foreach (DB::all('SELECT item_id, updated_at FROM item_images') as $r) $out[(int) $r['item_id']] = substr(md5((string) $r['updated_at']), 0, 8);
        return $out;
    }

    /** URL of an item's picture, or null. */
    public static function url(int $itemId, ?string $version): ?string
    {
        return $version === null ? null : url("/item-image/$itemId", ['v' => $version]);
    }

    /**
     * Give items of a bundled sample catalog their pictures (matched by exact item name; items that already
     * have a picture are left alone). Safe to run more than once.
     */
    public static function attachSamplePictures(): int
    {
        $n = 0;
        foreach (glob(self::SAMPLE_DIR . '/*/map.json') ?: [] as $mapFile) {
            $map = json_decode((string) file_get_contents($mapFile), true) ?: [];
            if (!$map) continue;
            $dir = dirname($mapFile);
            $names = array_keys($map);
            $place = implode(',', array_fill(0, count($names), '?'));
            $rows = DB::all("SELECT i.id, i.name FROM items i WHERE i.name IN ($place)
                             AND NOT EXISTS (SELECT 1 FROM item_images m WHERE m.item_id = i.id)", $names);
            foreach ($rows as $r) {
                $file = $dir . '/' . basename($map[$r['name']]);
                if (!is_file($file)) continue;
                $bytes = (string) file_get_contents($file);
                $mime = (@getimagesizefromstring($bytes))['mime'] ?? 'image/webp';
                DB::run('INSERT INTO item_images (item_id, mime, data, updated_at) VALUES (?, ?, ?, ?) ON CONFLICT (item_id) DO NOTHING',
                    [(int) $r['id'], $mime, base64_encode($bytes), now()]);
                $n++;
            }
        }
        return $n;
    }
}
