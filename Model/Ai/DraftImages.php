<?php
/**
 * SMCstylus_SeoLite – Product gallery reads and the store view label write behind the image_alt drafts.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\Ai;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Filesystem;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * "Without own label" is the audit's rule (image_no_label): an enabled image whose store view label and default label
 * are both empty. Images are sent to the model as a downscaled JPEG data URI (providers cannot fetch private or local
 * URLs, and Gemini takes data URIs only).
 */
class DraftImages
{
    /** Larger files are not read at all (the draft is then written from the product data only). */
    public const MAX_FILE_BYTES = 15000000;
    public const MAX_SIDE = 1024;
    /** Images above this many pixels are never decoded (decompression bombs: a small file can claim huge sizes). */
    public const MAX_PIXELS = 40000000;

    /** @var ResourceConnection */
    private ResourceConnection $resource;
    /** @var Filesystem */
    private Filesystem $filesystem;
    /** @var StoreManagerInterface */
    private StoreManagerInterface $storeManager;

    /**
     * @param ResourceConnection $resource
     * @param Filesystem $filesystem
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(ResourceConnection $resource, Filesystem $filesystem, StoreManagerInterface $storeManager)
    {
        $this->resource = $resource;
        $this->filesystem = $filesystem;
        $this->storeManager = $storeManager;
    }

    /**
     * Public URL of a gallery image: the store view's secure media URL, with its scheme and host replaced by $base
     * (Config::aiExportBaseUrl(), e.g. the live site of a test copy) when given. The media path is kept (pub/media,
     * media or any other), and a path in the setting is kept in front of it: https://www.example.com/shop/ gives
     * https://www.example.com/shop/pub/media/catalog/product/... A media URL on its own host (a CDN) is kept as it is.
     *
     * @param string $file gallery path (/a/b/name.jpg)
     * @param int $storeId
     * @param string $base '' or a base URL with a trailing slash
     * @return string
     */
    public function publicUrl(string $file, int $storeId, string $base = ''): string
    {
        $store = $this->storeManager->getStore($storeId);
        $media = (string)$store->getBaseUrl(UrlInterface::URL_TYPE_MEDIA, true);
        $sameHost = parse_url($media, PHP_URL_HOST) === parse_url((string)$store->getBaseUrl(UrlInterface::URL_TYPE_WEB, true), PHP_URL_HOST);
        if ($base !== '' && $sameHost) {
            $media = $base . ltrim((string)parse_url($media, PHP_URL_PATH), '/');
        }
        return rtrim($media, '/') . '/catalog/product/' . ltrim($file, '/');
    }

    /**
     * Enabled images of a product in a store view, in gallery order.
     *
     * @param int $productId
     * @param int $storeId
     * @return list<array{value_id:int,file:string,label:string}>
     */
    public function images(int $productId, int $storeId): array
    {
        $db = $this->resource->getConnection();
        $value = $this->resource->getTableName('catalog_product_entity_media_gallery_value');
        $select = $db->select()
            ->from(['l' => $this->resource->getTableName('catalog_product_entity_media_gallery_value_to_entity')], ['value_id'])
            ->join(['g' => $this->resource->getTableName('catalog_product_entity_media_gallery')], "g.value_id = l.value_id AND g.media_type = 'image' AND g.disabled = 0", ['file' => 'value'])
            ->joinLeft(['d' => $value], 'd.value_id = l.value_id AND d.entity_id = l.entity_id AND d.store_id = 0', [])
            ->joinLeft(['s' => $value], $db->quoteInto('s.value_id = l.value_id AND s.entity_id = l.entity_id AND s.store_id = ?', $storeId), [])
            ->columns(['label' => new \Zend_Db_Expr("COALESCE(NULLIF(s.label, ''), NULLIF(d.label, ''), '')")])
            ->where('l.entity_id = ?', $productId)
            ->where('COALESCE(s.disabled, d.disabled, 0) = 0')
            ->order([new \Zend_Db_Expr('COALESCE(s.position, d.position, 0)'), 'l.value_id']);
        return array_map(static fn (array $r) => ['value_id' => (int)$r['value_id'], 'file' => (string)$r['file'], 'label' => (string)$r['label']], $db->fetchAll($select));
    }

    /**
     * @param int $productId
     * @param int $storeId
     * @return list<int> value_ids of the enabled images without own label
     */
    public function unlabeled(int $productId, int $storeId): array
    {
        return array_column(array_filter($this->images($productId, $storeId), static fn ($i) => $i['label'] === ''), 'value_id');
    }

    /**
     * The image as a JPEG data URI, longest side at most MAX_SIDE; null when it cannot be read.
     *
     * @param string $file gallery path (/a/b/name.jpg)
     * @return string|null
     */
    public function dataUri(string $file): ?string
    {
        if ($file === '' || str_contains($file, '..') || !function_exists('imagecreatefromstring')) {
            return null;
        }
        $path = $this->filesystem->getDirectoryRead(DirectoryList::MEDIA)->getAbsolutePath('catalog/product/' . ltrim($file, '/'));
        if (!is_file($path) || filesize($path) > self::MAX_FILE_BYTES) {
            return null;
        }
        $size = @getimagesize($path);
        if (!$size || $size[0] < 1 || $size[1] < 1 || $size[0] * $size[1] > self::MAX_PIXELS
            || !in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)) {
            return null;
        }
        $img = @imagecreatefromstring((string)file_get_contents($path));
        if (!$img) {
            return null;
        }
        $w = imagesx($img);
        $h = imagesy($img);
        if (max($w, $h) > self::MAX_SIDE) {
            $scaled = imagescale($img, $w >= $h ? self::MAX_SIDE : (int)round($w * self::MAX_SIDE / $h), $w >= $h ? (int)round($h * self::MAX_SIDE / $w) : self::MAX_SIDE);
            imagedestroy($img);
            $img = $scaled ?: null;
        }
        if (!$img) {
            return null;
        }
        // Transparent areas become white instead of black.
        $canvas = imagecreatetruecolor(imagesx($img), imagesy($img));
        imagefill($canvas, 0, 0, (int)imagecolorallocate($canvas, 255, 255, 255));
        imagecopy($canvas, $img, 0, 0, 0, 0, imagesx($img), imagesy($img));
        imagedestroy($img);
        ob_start();
        imagejpeg($canvas, null, 80);
        $jpeg = (string)ob_get_clean();
        imagedestroy($canvas);
        return $jpeg !== '' ? 'data:image/jpeg;base64,' . base64_encode($jpeg) : null;
    }

    /**
     * Writes the store view label: the store row is replaced (the gallery resource has no update), keeping the
     * position and disabled flag it had (or the default row's), so an image hidden in this store view stays hidden.
     *
     * @param int $productId
     * @param int $valueId
     * @param int $storeId
     * @param string $label
     * @return bool false when the image is no longer in the product's gallery
     */
    public function setLabel(int $productId, int $valueId, int $storeId, string $label): bool
    {
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName('catalog_product_entity_media_gallery_value');
        $linked = (bool)$db->fetchOne($db->select()->from($this->resource->getTableName('catalog_product_entity_media_gallery_value_to_entity'), ['value_id'])
            ->where('value_id = ?', $valueId)->where('entity_id = ?', $productId));
        if (!$linked) {
            return false;
        }
        $base = $db->fetchRow($db->select()->from($table, ['position', 'disabled'])
            ->where('value_id = ?', $valueId)->where('entity_id = ?', $productId)->where('store_id IN (?)', [0, $storeId])
            ->order('store_id DESC')->limit(1)) ?: ['position' => null, 'disabled' => 0];
        $db->beginTransaction();
        try {
            $db->delete($table, ['value_id = ?' => $valueId, 'entity_id = ?' => $productId, 'store_id = ?' => $storeId]);
            $db->insert($table, [
                'value_id' => $valueId, 'store_id' => $storeId, 'entity_id' => $productId, 'label' => $label,
                'position' => $base['position'], 'disabled' => (int)$base['disabled'],
            ]);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
        return true;
    }
}
