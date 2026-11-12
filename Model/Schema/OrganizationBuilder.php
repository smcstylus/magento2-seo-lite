<?php
/**
 * SMCstylus_SeoLite – Organization node (home page only).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\Schema;

use Magento\Directory\Model\RegionFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\SeoLite\Model\Config;

/**
 * Per field: SeoLite value (store view, then default) -> Store Information -> omitted.
 */
class OrganizationBuilder
{
    /** @var Config */
    private Config $config;
    /** @var ScopeConfigInterface */
    private ScopeConfigInterface $scopeConfig;
    /** @var StoreManagerInterface */
    private StoreManagerInterface $storeManager;
    /** @var Filesystem */
    private Filesystem $filesystem;
    /** @var RegionFactory */
    private RegionFactory $regionFactory;
    /** @var Graph */
    private Graph $graph;
    /** @var PolicyBuilder */
    private PolicyBuilder $policy;

    /**
     * @param Config $config
     * @param ScopeConfigInterface $scopeConfig
     * @param StoreManagerInterface $storeManager
     * @param Filesystem $filesystem
     * @param RegionFactory $regionFactory
     * @param Graph $graph
     * @param PolicyBuilder $policy
     */
    public function __construct(
        Config $config,
        ScopeConfigInterface $scopeConfig,
        StoreManagerInterface $storeManager,
        Filesystem $filesystem,
        RegionFactory $regionFactory,
        Graph $graph,
        PolicyBuilder $policy
    ) {
        $this->config = $config;
        $this->scopeConfig = $scopeConfig;
        $this->storeManager = $storeManager;
        $this->filesystem = $filesystem;
        $this->regionFactory = $regionFactory;
        $this->graph = $graph;
        $this->policy = $policy;
    }

    /**
     * Organization name: SeoLite, then Store Information, then the store view name.
     *
     * @return string
     */
    public function name(): string
    {
        $store = $this->storeManager->getStore();
        $sid = (int)$store->getId();
        return $this->config->organization($sid)['name']
            ?: trim((string)$this->scopeConfig->getValue('general/store_information/name', ScopeInterface::SCOPE_STORE, $sid))
            ?: (string)$store->getName();
    }

    /**
     * @param bool $compact name, url and logo only (pages other than home that reference the Organization)
     * @return array<string,mixed>
     */
    public function build(bool $compact = false): array
    {
        $store = $this->storeManager->getStore();
        $sid = (int)$store->getId();
        $org = $this->config->organization($sid);
        if ($compact) {
            return Graph::clean([
                '@type' => 'Organization',
                '@id' => $this->graph->id('organization'),
                'name' => $this->name(),
                'url' => $this->graph->baseUrl(),
                'logo' => $this->logo($store, $org['logo']),
            ]);
        }
        $si = fn (string $k): string => trim((string)$this->scopeConfig->getValue('general/store_information/' . $k, ScopeInterface::SCOPE_STORE, $sid));
        $phone = $org['phone'] ?: $si('phone');
        $email = $org['email'] ?: trim((string)$this->scopeConfig->getValue('trans_email/ident_general/email', ScopeInterface::SCOPE_STORE, $sid));
        $siCountry = $si('country_id');
        $country = $org['country'] ?: $siCountry;
        $street = $org['street'] ?: trim($si('street_line1') . ' ' . $si('street_line2'));
        $region = '';
        if ($country === $siCountry && ctype_digit($si('region_id')) && (int)$si('region_id') > 0) {
            $region = (string)$this->regionFactory->create()->load((int)$si('region_id'))->getName();
        } elseif ($country === $siCountry && $si('region_id') !== '' && !ctype_digit($si('region_id'))) {
            $region = $si('region_id'); // free-text region of countries without a region list
        }
        $node = [
            '@type' => 'Organization',
            '@id' => $this->graph->id('organization'),
            'name' => $this->name(),
            'legalName' => $org['legal_name'],
            'url' => $this->graph->baseUrl(),
            'logo' => $this->logo($store, $org['logo']),
            'email' => $email,
            'telephone' => $phone,
            'address' => [
                '@type' => 'PostalAddress',
                'streetAddress' => $street,
                'addressLocality' => $org['city'] ?: $si('city'),
                'postalCode' => $org['postcode'] ?: $si('postcode'),
                'addressRegion' => $region,
                'addressCountry' => $country,
            ],
            'vatID' => $org['vat_id'] ?: $si('merchant_vat_number'),
            'sameAs' => $this->config->socialProfiles($sid),
            'contactPoint' => ($phone !== '' || $email !== '') ? [
                '@type' => 'ContactPoint',
                'contactType' => 'customer service',
                'telephone' => $phone,
                'email' => $email,
                'availableLanguage' => $this->config->languageCode($sid),
            ] : null,
            'hasMerchantReturnPolicy' => $this->policy->returnPolicy($store),
            'hasShippingService' => $this->policy->shippingService($store),
        ];
        // An address without a street and country is not worth emitting.
        if ($street === '' && $country === '') {
            unset($node['address']);
        }
        return Graph::clean($node);
    }

    /**
     * @param \Magento\Store\Api\Data\StoreInterface $store
     * @param string $seoLiteLogo media-relative path or ''
     * @return array<string,mixed>|null
     */
    private function logo($store, string $seoLiteLogo): ?array
    {
        $rel = $seoLiteLogo;
        if ($rel === '') {
            $theme = ltrim(trim((string)$this->scopeConfig->getValue('design/header/logo_src', ScopeInterface::SCOPE_STORE, (int)$store->getId())), '/');
            $rel = $theme !== '' ? 'logo/' . $theme : '';
        }
        if ($rel === '') {
            return null;
        }
        $logo = ['@type' => 'ImageObject', 'url' => $store->getBaseUrl(UrlInterface::URL_TYPE_MEDIA) . $rel];
        $file = $this->filesystem->getDirectoryRead(DirectoryList::MEDIA)->getAbsolutePath($rel);
        $size = is_file($file) ? @getimagesize($file) : false; // false for SVG: no dimensions then
        if ($size) {
            $logo['width'] = $size[0];
            $logo['height'] = $size[1];
        }
        return $logo;
    }
}
