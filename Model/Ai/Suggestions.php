<?php
/**
 * SMCstylus_SeoLite – AI suggestions for the SEO panel: the card state at render time and the generate call.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\Ai;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Backend\Model\UrlInterface as BackendUrl;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\MainCore\Model\Ai\AiException;
use SMCstylus\MainCore\Model\Ai\AiService;
use SMCstylus\MainCore\Model\Ai\Settings;
use SMCstylus\SeoLite\Model\Config;
use SMCstylus\SeoLite\Model\Config\Source\Reasoning;

/**
 * Talks to MainCore's AiService as SMCstylus_SeoLite. Nothing is saved: the result goes back to the browser, which
 * fills the form fields when the editor presses Apply.
 */
class Suggestions
{
    public const CALLER = 'SMCstylus_SeoLite';
    public const VARIANTS = 3;
    private const TYPES = ['product', 'category', 'cms_page', 'blog_post', 'blog_category', 'blog_tag', 'blog_topic'];
    /** Entity type => the host form's ACL resources (any one allows); the panel follows who may edit the host. */
    public const HOST_RESOURCES = [
        'product' => ['Magento_Catalog::products'],
        'category' => ['Magento_Catalog::categories'],
        'cms_page' => ['Magento_Cms::page'],
        'blog_post' => ['SMCstylus_Blog::post'],
        'blog_category' => ['SMCstylus_Blog::category'],
        'blog_tag' => ['SMCstylus_Blog::tag'],
        'blog_topic' => ['SMCstylus_Blog::topic'],
    ];
    private const CURRENT = ['title', 'description', 'keyphrase', 'og_title', 'og_description'];

    /** @var AiService */
    private AiService $ai;
    /** @var Settings */
    private Settings $aiSettings;
    /** @var Config */
    private Config $config;
    /** @var PromptBuilder */
    private PromptBuilder $prompts;
    /** @var StoreManagerInterface */
    private StoreManagerInterface $storeManager;
    /** @var ScopeConfigInterface */
    private ScopeConfigInterface $scopeConfig;
    /** @var BackendUrl */
    private BackendUrl $backendUrl;

    /**
     * @param AiService $ai
     * @param Settings $aiSettings
     * @param Config $config
     * @param PromptBuilder $prompts
     * @param StoreManagerInterface $storeManager
     * @param ScopeConfigInterface $scopeConfig
     * @param BackendUrl $backendUrl
     */
    public function __construct(
        AiService $ai,
        Settings $aiSettings,
        Config $config,
        PromptBuilder $prompts,
        StoreManagerInterface $storeManager,
        ScopeConfigInterface $scopeConfig,
        BackendUrl $backendUrl
    ) {
        $this->ai = $ai;
        $this->aiSettings = $aiSettings;
        $this->config = $config;
        $this->prompts = $prompts;
        $this->storeManager = $storeManager;
        $this->scopeConfig = $scopeConfig;
        $this->backendUrl = $backendUrl;
    }

    /**
     * The AI card for the panel config. Reads stored data only (providers, stored model lists, settings).
     *
     * @param string $type
     * @param int $id
     * @param int $storeId 0 = the default store view
     * @return array
     */
    public function card(string $type, int $id, int $storeId): array
    {
        $store = $this->store($storeId);
        $card = [
            'on' => false,
            'reason' => 'off',
            'offUrl' => $this->backendUrl->getUrl('adminhtml/system_config/edit', ['section' => 'smc_main_core']),
        ];
        $providers = [];
        foreach ($this->ai->listProviders() as $p) {
            if ($p['enabled'] && $p['connected']) {
                $providers[$p['code']] = ['code' => $p['code'], 'label' => $p['label']];
            }
        }
        if (!$providers) {
            // AI is on and open to this module, only no provider is connected: its own message.
            $card['reason'] = $this->aiSettings->isEnabled() && $this->aiSettings->isModuleAllowed(self::CALLER) ? 'no_provider' : 'off';
            return $card;
        }
        $provider = $this->config->aiProvider();
        $model = $this->config->aiModel();
        if (!isset($providers[$provider])) {
            $provider = (string)$this->aiSettings->defaultProvider();
            $model = '';
        }
        if (!isset($providers[$provider])) {
            $provider = (string)array_key_first($providers);
            $model = '';
        }
        if (!$this->ai->isAvailable(self::CALLER, $provider)) {
            return $card;
        }
        $model = $model ?: (string)$this->aiSettings->defaultModel($provider);
        $locale = $this->locale($store->getId());
        return [
            'on' => true,
            'reason' => '',
            'url' => $this->backendUrl->getUrl('smcseolite/ai/generate'),
            'modelsUrl' => $this->backendUrl->getUrl('smcseolite/ai/models'),
            'providers' => array_values($providers),
            'provider' => $provider,
            // Only the selected one: the full list is fetched by the card when it opens (no provider call on render).
            'model' => $model,
            'agents' => array_column($this->agents(), 'name'),
            'reasoning' => $this->config->aiReasoning(),
            'language' => $this->language($locale) . ' (' . __('store view %1', strtoupper((string)$store->getCode())) . ', ' . $locale . ')',
            'type' => $type,
            'id' => $id,
            'store' => $storeId,
        ] + $card;
    }

    /**
     * The model list of a connected provider (fetched when the card opens or the provider changes).
     *
     * @param string $provider
     * @return list<array{id:string,label:string}>
     * @throws LocalizedException
     */
    public function models(string $provider): array
    {
        $known = array_filter($this->ai->listProviders(), static fn ($p) => $p['code'] === $provider && $p['enabled'] && $p['connected']);
        if (!$known || !$this->ai->isAvailable(self::CALLER, $provider)) {
            throw new LocalizedException(__('This AI provider is not available.'));
        }
        return array_map(
            static fn (array $m) => ['id' => $m['id'], 'label' => $m['label'] . ($m['free'] ? ' (free)' : '')],
            $this->ai->listModels($provider)
        );
    }

    /**
     * @param array{type:string,id:int,store:int,action:string,provider:string,model:string,agent:int,name:string,current:array,reasoning?:string} $req
     * @return array{suggestions:array<string,list<string>>,limits:array,agent:string,provider:string,model:string}
     * @throws AiException
     * @throws LocalizedException bad request, or the model answered with nothing usable
     */
    public function generate(array $req): array
    {
        if (!in_array($req['type'], self::TYPES, true) || !isset(PromptBuilder::ACTIONS[$req['action']])) {
            throw new LocalizedException(__('Unknown request.'));
        }
        $agents = $this->agents();
        $agent = $agents[$req['agent']] ?? $agents[0];
        $store = $this->store($req['store']);
        $locale = $this->locale($store->getId());
        $current = [];
        foreach (self::CURRENT as $k) {
            $v = $req['current'][$k] ?? '';
            $current[$k] = is_string($v) ? mb_substr($this->prompts->clean($v), 0, 500) : '';
        }
        $prompt = $this->prompts->prompt([
            'type' => $req['type'],
            'action' => $req['action'],
            'agent' => $agent,
            'language' => $this->language($locale, 'en'),
            'locale' => $locale,
            'name' => mb_substr($this->prompts->clean($req['name']), 0, 300),
            'context' => $this->prompts->context($req['type'], $req['id'], (int)$store->getId()),
            'current' => $current,
        ]);
        $keys = PromptBuilder::ACTIONS[$req['action']];
        try {
            $raw = $this->ai->generateText(
                self::CALLER,
                $prompt,
                $req['provider'] !== '' ? $req['provider'] : null,
                $req['model'] !== '' ? $req['model'] : null,
                ['temperature' => 0.7, 'reasoning' => in_array($req['reasoning'] ?? '', Reasoning::VALUES, true) ? $req['reasoning'] : $this->config->aiReasoning(), 'max_tokens' => min(3000, 600 + 400 * count($keys))]
            );
        } catch (AiException $e) {
            if ($e->errorCode !== 'bad_response') {
                throw $e;
            }
            throw new AiException('bad_response', __('The model returned no text. Reasoning models can spend the whole budget thinking: choose a non-reasoning model in the AI card or in SeoLite settings.'), $e);
        }
        $suggestions = self::parse($raw, $keys, $agent['max_title'], $agent['max_description']);
        if (!$suggestions) {
            throw new LocalizedException(__('The model did not return usable suggestions. Try again or pick another model.'));
        }
        return ['suggestions' => $suggestions, 'limits' => ['max_title' => $agent['max_title'], 'max_description' => $agent['max_description']],
            'agent' => $agent['name'], 'provider' => $req['provider'], 'model' => $req['model']];
    }

    /**
     * Lenient parse: code fences and text around the object are ignored; only the asked keys are kept, strings only,
     * duplicates dropped, texts within the limit first, at most VARIANTS each.
     *
     * @param string $raw
     * @param string[] $keys response keys asked for
     * @param int $maxTitle
     * @param int $maxDescription
     * @return array<string,list<string>> empty when nothing usable came back
     */
    public static function parse(string $raw, array $keys, int $maxTitle, int $maxDescription): array
    {
        $raw = (string)preg_replace('/```[a-z]*/i', '', $raw);
        $start = strpos($raw, '{');
        $end = strrpos($raw, '}');
        $data = $start !== false && $end !== false && $end > $start ? json_decode(substr($raw, $start, $end - $start + 1), true) : null;
        if (!is_array($data)) {
            return [];
        }
        $out = [];
        foreach ($keys as $key) {
            $max = in_array($key, ['descriptions', 'og_descriptions'], true) ? $maxDescription : ($key === 'keyphrases' ? 80 : $maxTitle);
            $items = [];
            foreach (is_array($data[$key] ?? null) ? $data[$key] : [] as $item) {
                $item = is_string($item) ? trim(preg_replace('/\s+/u', ' ', $item)) : '';
                if ($item !== '' && !in_array($item, $items, true)) {
                    $items[] = $item;
                }
            }
            // Stable: the ones that fit come first, so a long answer never pushes out a usable one.
            usort($items, static fn ($a, $b) => (mb_strlen($a) > $max) <=> (mb_strlen($b) > $max));
            if ($items) {
                $out[$key] = array_slice($items, 0, self::VARIANTS);
            }
        }
        return $out;
    }

    /**
     * Agents from the settings with the limits made numeric; a single default one when none is set.
     *
     * @return list<array{name:string,instructions:string,tone:string,max_title:int,max_description:int}>
     */
    private function agents(): array
    {
        $out = [];
        foreach ($this->config->aiAgents() ?: [['name' => (string)__('Balanced SEO'), 'instructions' => '', 'tone' => '', 'max_title' => '', 'max_description' => '']] as $a) {
            $a['max_title'] = max(20, min(120, (int)$a['max_title'] ?: 60));
            $a['max_description'] = max(60, min(320, (int)$a['max_description'] ?: 160));
            $out[] = $a;
        }
        return $out;
    }

    /**
     * @param int $storeId
     * @return \Magento\Store\Api\Data\StoreInterface the store view, or the default store view for 0
     */
    private function store(int $storeId)
    {
        return $storeId > 0 ? $this->storeManager->getStore($storeId) : $this->storeManager->getDefaultStoreView();
    }

    /**
     * @param int|string $storeId
     * @return string e.g. ro_RO
     */
    private function locale($storeId): string
    {
        return (string)($this->scopeConfig->getValue('general/locale/code', ScopeInterface::SCOPE_STORE, $storeId) ?: 'en_US');
    }

    /**
     * @param string $locale
     * @param string|null $in language to name it in; null = its own
     * @return string
     */
    private function language(string $locale, ?string $in = null): string
    {
        $name = class_exists(\Locale::class) ? \Locale::getDisplayLanguage($locale, $in ?? $locale) : '';
        return $name !== '' ? mb_strtoupper(mb_substr($name, 0, 1)) . mb_substr($name, 1) : $locale;
    }
}
