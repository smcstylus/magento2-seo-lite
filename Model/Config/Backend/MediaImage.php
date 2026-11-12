<?php
/**
 * SMCstylus_SeoLite – Image field of the settings (Organization logo, default OG image) checked by Main Core's guard.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\Config\Backend;

use Magento\Config\Model\Config\Backend\File\RequestData\RequestDataInterface;
use Magento\Config\Model\Config\Backend\Image;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Model\Context;
use Magento\Framework\Model\ResourceModel\AbstractResource;
use Magento\Framework\Registry;
use Magento\MediaStorage\Model\File\UploaderFactory;
use SMCstylus\MainCore\Model\Image\MediaPathGuard;

/**
 * An upload must be a png/jpeg/webp inside the decode caps of Main Core's MediaPathGuard (GIF is refused); anything
 * else is deleted again and the save fails. A logo under 112 px on a side is saved with a warning.
 */
class MediaImage extends Image
{
    /** Google's minimum for a logo shown next to the company name. */
    public const LOGO_MIN_SIDE = 112;
    private const UPLOAD_DIR = 'smc_seolite';

    /** @var MediaPathGuard */
    private MediaPathGuard $guard;
    /** @var ManagerInterface */
    private ManagerInterface $messages;

    /**
     * @param Context $context
     * @param Registry $registry
     * @param ScopeConfigInterface $config
     * @param TypeListInterface $cacheTypeList
     * @param UploaderFactory $uploaderFactory
     * @param RequestDataInterface $requestData
     * @param Filesystem $filesystem
     * @param MediaPathGuard $guard
     * @param ManagerInterface $messages
     * @param AbstractResource|null $resource
     * @param AbstractDb|null $resourceCollection
     * @param array $data
     */
    public function __construct(
        Context $context,
        Registry $registry,
        ScopeConfigInterface $config,
        TypeListInterface $cacheTypeList,
        UploaderFactory $uploaderFactory,
        RequestDataInterface $requestData,
        Filesystem $filesystem,
        MediaPathGuard $guard,
        ManagerInterface $messages,
        AbstractResource $resource = null,
        AbstractDb $resourceCollection = null,
        array $data = []
    ) {
        $this->guard = $guard;
        $this->messages = $messages;
        parent::__construct(
            $context,
            $registry,
            $config,
            $cacheTypeList,
            $uploaderFactory,
            $requestData,
            $filesystem,
            $resource,
            $resourceCollection,
            $data
        );
    }

    /**
     * @inheritdoc
     */
    public function beforeSave()
    {
        $uploaded = !empty($this->getFileData());
        parent::beforeSave();
        $value = $uploaded ? (string)$this->getValue() : '';
        if ($value === '') {
            return $this;
        }
        $relative = self::UPLOAD_DIR . '/' . ltrim($value, '/');
        $real = $this->guard->isValidRelative($relative) ? $this->guard->confine($relative) : null;
        $info = $real !== null ? $this->guard->inspect($real) : null;
        if ($info === null) {
            try {
                $this->_mediaDirectory->delete($relative);
            } catch (\Exception) {
                // Nothing more to clean: the file is not linked from any setting.
            }
            throw new LocalizedException(__(
                'The image must be a PNG, JPG or WebP of at most %1 px on a side and %2 megapixels.',
                MediaPathGuard::MAX_SOURCE_SIDE,
                (int)(MediaPathGuard::MAX_SOURCE_PIXELS / 1000000)
            ));
        }
        if (str_ends_with((string)$this->getPath(), 'organization/logo') && min($info['width'], $info['height']) < self::LOGO_MIN_SIDE) {
            $this->messages->addWarningMessage(__(
                'The logo is %1 x %2 px. Google needs at least %3 x %3 px; a smaller logo may not be shown next to your company name. The logo was saved anyway.',
                $info['width'],
                $info['height'],
                self::LOGO_MIN_SIDE
            ));
        }
        return $this;
    }

    /**
     * @inheritdoc
     */
    protected function _getAllowedExtensions()
    {
        return ['jpg', 'jpeg', 'png', 'webp'];
    }
}
