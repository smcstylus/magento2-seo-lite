<?php
/**
 * SMCstylus_SeoLite – Open Graph image upload from the SMCstylus SEO panel.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Controller\Adminhtml\Og;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Filesystem;
use Magento\Framework\Image\AdapterFactory;
use Magento\Framework\UrlInterface;
use Magento\MediaStorage\Model\File\UploaderFactory;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\MainCore\Model\Image\MediaPathGuard;
use SMCstylus\SeoLite\Ui\PanelBuilder;

/**
 * Stores the image straight in media/smc_seolite/og and answers in the file-uploader format. The panel keeps the
 * media-relative path; nothing is linked until the entity is saved (an image uploaded and never saved stays as a
 * file, like Magento's own uploads).
 */
class Upload extends Action implements HttpPostActionInterface
{
    /** The panel follows the host form's ACL: whoever edits a product, category, page or Blog entry may upload. */
    private const HOST_RESOURCES = [
        'Magento_Catalog::products', 'Magento_Catalog::categories', 'Magento_Cms::page',
        'SMCstylus_Blog::post', 'SMCstylus_Blog::category', 'SMCstylus_Blog::tag', 'SMCstylus_Blog::topic',
    ];
    private const EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];
    private const MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    /** @var JsonFactory */
    private JsonFactory $json;
    /** @var UploaderFactory */
    private UploaderFactory $uploaderFactory;
    /** @var Filesystem */
    private Filesystem $filesystem;
    /** @var AdapterFactory */
    private AdapterFactory $imageAdapterFactory;
    /** @var StoreManagerInterface */
    private StoreManagerInterface $storeManager;
    /** @var MediaPathGuard */
    private MediaPathGuard $guard;

    /**
     * @param Context $context
     * @param JsonFactory $json
     * @param UploaderFactory $uploaderFactory
     * @param Filesystem $filesystem
     * @param AdapterFactory $imageAdapterFactory
     * @param StoreManagerInterface $storeManager
     * @param MediaPathGuard $guard
     */
    public function __construct(
        Context $context,
        JsonFactory $json,
        UploaderFactory $uploaderFactory,
        Filesystem $filesystem,
        AdapterFactory $imageAdapterFactory,
        StoreManagerInterface $storeManager,
        MediaPathGuard $guard
    ) {
        parent::__construct($context);
        $this->json = $json;
        $this->uploaderFactory = $uploaderFactory;
        $this->filesystem = $filesystem;
        $this->imageAdapterFactory = $imageAdapterFactory;
        $this->storeManager = $storeManager;
        $this->guard = $guard;
    }

    /**
     * @inheritdoc
     */
    protected function _isAllowed()
    {
        foreach (self::HOST_RESOURCES as $resource) {
            if ($this->_authorization->isAllowed($resource)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @inheritdoc
     */
    public function execute()
    {
        $result = $this->json->create();
        try {
            $fileId = PanelBuilder::PREFIX . 'og_image';
            $uploader = $this->uploaderFactory->create(['fileId' => $fileId]);
            if ((int)($_FILES[$fileId]['size'] ?? 0) > PanelBuilder::OG_MAX_BYTES) {
                throw new \RuntimeException((string)__('The image is larger than %1 MB.', PanelBuilder::OG_MAX_BYTES / 1048576));
            }
            $uploader->setAllowedExtensions(self::EXTENSIONS);
            if (!$uploader->checkMimeType(self::MIME_TYPES)) {
                throw new \RuntimeException((string)__('Only JPG, PNG or WebP images can be uploaded.'));
            }
            $uploader->addValidateCallback('smc_seolite_og', $this->imageAdapterFactory->create(), 'validateUploadFile');
            $uploader->setAllowRenameFiles(true);
            $uploader->setFilesDispersion(false);
            $dir = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA)->getAbsolutePath(PanelBuilder::OG_DIR);
            $saved = $uploader->save($dir);
            if (!$saved) {
                throw new \RuntimeException((string)__('The file could not be saved.'));
            }
            $file = PanelBuilder::OG_DIR . '/' . $saved['file'];
            // Main Core's guard: path rules, no symlink out of pub/media, and the decode caps (header only).
            $real = $this->guard->isValidRelative($file) ? $this->guard->confine($file) : null;
            if ($real === null || $this->guard->inspect($real) === null) {
                $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA)->delete($file);
                throw new \RuntimeException((string)__(
                    'The image must be a PNG, JPG or WebP of at most %1 px on a side and %2 megapixels.',
                    MediaPathGuard::MAX_SOURCE_SIDE,
                    (int)(MediaPathGuard::MAX_SOURCE_PIXELS / 1000000)
                ));
            }
            return $result->setData([
                'name' => $saved['file'],
                'file' => $file,
                'size' => (int)$saved['size'],
                'type' => (string)$saved['type'],
                'url' => $this->storeManager->getStore()->getBaseUrl(UrlInterface::URL_TYPE_MEDIA) . $file,
            ]);
        } catch (\Exception $e) {
            return $result->setData(['error' => $e->getMessage(), 'errorcode' => $e->getCode()]);
        }
    }
}
