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

use Magento\Framework\App\Area;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Backend\Model\UrlInterface as BackendUrl;
use Magento\Store\Model\App\Emulation;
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
    /** Content action of the panel => fields it asks for (PromptBuilder::SINGLE_FIELDS keys). */
    public const CONTENT_ACTIONS = [
        'all' => ['name', 'description', 'short_description'],
        'name' => ['name'],
        'description' => ['description'],
        'short_description' => ['short_description'],
    ];
    /** What the Content row does with the template and the current text: none = built-in tasks, template = the shop's
     * instructions, adapt = those + the current text as source, keep = those + the current text kept as far as possible. */
    public const TEMPLATE_MODES = ['none', 'template', 'adapt', 'keep'];
    /** Fields whose current text the form may send. */
    private const CURRENT_FIELDS = ['name', 'description', 'short_description'];
    /** AI template key => its name in the "template in use" line of the panel. */
    private const TEMPLATE_LABELS = [
        'meta_title' => 'SEO title',
        'meta_description' => 'Meta description',
        'keyphrase' => 'Focus keyphrase',
        'social' => 'Social',
        'content_name' => 'Product name',
        'content_description' => 'Description',
        'content_short_description' => 'Short description',
    ];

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
    /** @var DraftImages */
    private DraftImages $images;
    /** @var Emulation */
    private Emulation $emulation;
    /** @var DynamicValues */
    private DynamicValues $dynamicValues;

    /**
     * @param AiService $ai
     * @param Settings $aiSettings
     * @param Config $config
     * @param PromptBuilder $prompts
     * @param StoreManagerInterface $storeManager
     * @param ScopeConfigInterface $scopeConfig
     * @param BackendUrl $backendUrl
     * @param DraftImages $images
     * @param Emulation $emulation
     * @param DynamicValues $dynamicValues
     */
    public function __construct(
        AiService $ai,
        Settings $aiSettings,
        Config $config,
        PromptBuilder $prompts,
        StoreManagerInterface $storeManager,
        ScopeConfigInterface $scopeConfig,
        BackendUrl $backendUrl,
        DraftImages $images,
        Emulation $emulation,
        DynamicValues $dynamicValues
    ) {
        $this->ai = $ai;
        $this->aiSettings = $aiSettings;
        $this->config = $config;
        $this->prompts = $prompts;
        $this->storeManager = $storeManager;
        $this->scopeConfig = $scopeConfig;
        $this->backendUrl = $backendUrl;
        $this->images = $images;
        $this->emulation = $emulation;
        $this->dynamicValues = $dynamicValues;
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
            // Products only: the Content row, the template switches and "Generate AI prompt" (no AI call, so also
            // while AI is off).
            'product' => $type === 'product',
            'promptUrl' => $type === 'product' ? $this->backendUrl->getUrl('smcseolite/ai/prompt') : '',
            'type' => $type,
            'id' => $id,
            'store' => $storeId,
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
            'contentUrl' => $this->backendUrl->getUrl('smcseolite/ai/content'),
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
     * @param array{type:string,id:int,store:int,action:string,provider:string,model:string,agent:int,name:string,current:array,reasoning?:string,template?:bool} $req
     *        template: send the store view's AI templates (products only; the Metadata row's switch)
     * @return array{suggestions:array<string,list<string>>,warnings:list<string>,limits:array,agent:string,provider:string,model:string,source:string}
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
        $useTemplates = !empty($req['template']) && $req['type'] === 'product';
        $templates = $useTemplates ? $this->templates((int)$store->getId()) : [];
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
            'templates' => $templates,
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
        // Markers become the current plain value (product); on other entities they are reported, never left silent.
        $converted = $this->dynamicValues->convertLists($suggestions, (string)$req['type'], (int)$req['id'], (int)$store->getId());
        return ['suggestions' => $converted['lists'], 'warnings' => $converted['warnings'], 'limits' => ['max_title' => $agent['max_title'], 'max_description' => $agent['max_description']],
            'agent' => $agent['name'], 'provider' => $req['provider'], 'model' => $req['model'],
            'source' => $this->source(array_map(static fn ($k) => PromptBuilder::META_TEMPLATES[$k], $keys), $templates, $store)];
    }

    /**
     * The panel's Content row: product name, description and short description generated on the spot, cleaned like
     * a draft (DraftApplier::clean()). Saves nothing: the editor puts a value in the form field and presses Save.
     * "all" asks for the three in one call; a key missing from that answer is asked again alone, once.
     *
     * @param array{id:int,store:int,action:string,provider:string,model:string,agent:int,reasoning?:string,template?:bool,template_mode?:string,current?:array<string,string>} $req template_mode wins over the old
     *        "template" flag (true = template); current = the form's text by field, used by adapt and keep
     * @return array{values:array<string,string>,agent:string,provider:string,model:string,source:string}
     * @throws AiException
     * @throws LocalizedException bad request, unsaved product, or the model answered with nothing usable
     */
    public function content(array $req): array
    {
        $fields = self::CONTENT_ACTIONS[$req['action']] ?? null;
        if ($fields === null) {
            throw new LocalizedException(__('Unknown request.'));
        }
        $agents = $this->agents();
        $agent = $agents[$req['agent']] ?? $agents[0];
        $store = $this->store($req['store']);
        $sid = (int)$store->getId();
        $context = $this->draftContext('product', $req['id'], 'description', $sid);
        if ($context['name'] === '') {
            throw new LocalizedException(__('Save the product first: the AI reads its saved data.'));
        }
        $mode = in_array($req['template_mode'] ?? '', self::TEMPLATE_MODES, true) ? $req['template_mode'] : (!empty($req['template']) ? 'template' : 'none');
        $templates = $mode !== 'none' ? $this->templates($sid) : [];
        $current = [];
        foreach (self::CURRENT_FIELDS as $field) {
            $current[$field] = (string)($req['current'][$field] ?? '');
        }
        $hasCurrent = in_array($mode, ['adapt', 'keep'], true) && array_filter(array_intersect_key($current, array_flip($fields)), static fn ($t) => trim($t) !== '');
        $locale = $this->locale($sid);
        $provider = $req['provider'] !== '' ? $req['provider'] : null;
        $model = $req['model'] !== '' ? $req['model'] : null;
        $options = ['temperature' => 0.7,
            'reasoning' => in_array($req['reasoning'] ?? '', Reasoning::VALUES, true) ? $req['reasoning'] : $this->config->aiReasoning()];
        $call = fn (array $ask): array => $this->contentCall($ask, $req['id'], $sid, $agent, $context, $templates, $locale, $provider, $model, $options, $mode, $current);
        $answer = count($fields) > 1 ? $call($fields) : [];
        $values = [];
        foreach ($fields as $field) {
            $value = ($answer[$field] ?? '') !== '' ? $answer[$field] : $call([$field])[$field];
            if ($value !== '') {
                $values[$field] = $value;
            }
        }
        if (!$values) {
            throw new LocalizedException(__('The model did not return usable suggestions. Try again or pick another model.'));
        }
        // Markers become spans (description) or plain text (name, short description) in the product's own store view.
        $converted = $this->dynamicValues->convert($values, $req['id'], $sid);
        return ['values' => $converted['values'], 'warnings' => $converted['warnings'], 'agent' => (string)$agent['name'],
            'provider' => (string)$provider, 'model' => (string)$model,
            'source' => $this->source(array_map(static fn ($f) => PromptBuilder::SINGLE_FIELDS[$f], $fields), $templates, $store,
                in_array($mode, ['adapt', 'keep'], true) ? ($hasCurrent ? $mode : 'empty') : '')];
    }

    /**
     * One Content call; the description gets the product images of "Images sent with product description drafts".
     *
     * @param list<string> $fields
     * @param int $id
     * @param int $sid
     * @param array $agent
     * @param array $context
     * @param array<string,string> $templates
     * @param string $locale
     * @param string|null $provider
     * @param string|null $model
     * @param array $options
     * @param string $mode TEMPLATE_MODES
     * @param array<string,string> $current the form's text by field (adapt, keep)
     * @return array<string,string> cleaned values by field ('' = unusable)
     * @throws AiException
     */
    private function contentCall(array $fields, int $id, int $sid, array $agent, array $context, array $templates, string $locale, ?string $provider, ?string $model, array $options, string $mode, array $current): array
    {
        $in = ['fields' => $fields, 'templates' => $templates, 'agent' => $agent, 'context' => $context, 'locale' => $locale,
            'language' => $this->language($locale, 'en'), 'mode' => $mode, 'current' => $current];
        [$uris, $files] = in_array('description', $fields, true) ? $this->productImages($id, $sid, $this->config->aiDescriptionImages($sid)) : [[], []];
        $options['max_tokens'] = in_array('description', $fields, true) ? 3500 : 800;
        try {
            $raw = $this->ask($this->prompts->fields($in + ['images' => count($uris)]), (string)$provider, $model, $options, $uris, $files, $sid,
                fn () => $this->prompts->fields($in + ['images' => 0]))['text'];
        } catch (AiException $e) {
            if ($e->errorCode !== 'bad_response') {
                throw $e;
            }
            throw new AiException('bad_response', __('The model returned no text. Reasoning models can spend the whole budget thinking: choose a non-reasoning model in the AI card or in SeoLite settings.'), $e);
        }
        $data = self::json($raw) ?? self::unclosed($raw, $fields);
        $out = [];
        foreach ($fields as $field) {
            $out[$field] = DraftApplier::clean($field, $data[$field] ?? '');
        }
        return $out;
    }

    /**
     * The value of a one-key answer whose JSON the model left unclosed ({"description": "<p>... without the closing
     * quote or brace), which free models often do after a long text.
     *
     * @param string $raw
     * @param list<string> $fields
     * @return array<string,string> [] when it is not such an answer
     */
    public static function unclosed(string $raw, array $fields): array
    {
        if (count($fields) !== 1 || !preg_match('/"' . preg_quote($fields[0], '/') . '"\s*:\s*"(.*)$/s', $raw, $m)) {
            return [];
        }
        $text = (string)preg_replace('/"?\s*}?\s*(```)?\s*$/', '', $m[1]);
        $value = json_decode('"' . $text . '"');
        return [$fields[0] => is_string($value) ? $value : stripcslashes($text)];
    }

    /**
     * The store view's AI templates (Config::AI_TEMPLATES => text, '' = built-in).
     *
     * @param int $storeId
     * @return array<string,string>
     */
    public function templates(int $storeId): array
    {
        $out = [];
        foreach (Config::AI_TEMPLATES as $key) {
            $out[$key] = $this->config->aiTemplate($key, $storeId);
        }
        return $out;
    }

    /**
     * The "template in use" line of a result: store view, then which fields used a template and which the built-in.
     *
     * @param list<string> $keys template keys of the request
     * @param array<string,string> $templates those sent ([] = switch off)
     * @param \Magento\Store\Api\Data\StoreInterface $store
     * @param string $current '' = not asked, adapt|keep = the current text was sent, empty = asked but there was none
     * @return string
     */
    private function source(array $keys, array $templates, $store, string $current = ''): string
    {
        $used = [];
        $builtIn = [];
        foreach (array_unique($keys) as $key) {
            if (($templates[$key] ?? '') !== '') {
                $used[] = (string)__(self::TEMPLATE_LABELS[$key]);
            } else {
                $builtIn[] = (string)__(self::TEMPLATE_LABELS[$key]);
            }
        }
        $parts = [(string)__('Store view %1', strtoupper((string)$store->getCode()))];
        if ($used) {
            $parts[] = (string)__('template: %1', implode(', ', $used));
        }
        if ($builtIn) {
            $parts[] = (string)__('built-in: %1', implode(', ', $builtIn));
        }
        if ($current !== '') {
            $parts[] = match ($current) {
                'adapt' => (string)__('current text (adapted)'),
                'keep' => (string)__('current text (kept as far as possible)'),
                default => (string)__('current text empty, template only'),
            };
        }
        return implode(' · ', $parts);
    }

    /**
     * One background draft for the cron worker (Cron\AiDrafts): provider, model and first agent of the settings,
     * the store view's language. Saves nothing; the text is already cleaned for its field (DraftApplier::clean()).
     *
     * @param array $row draft row: entity_type, entity_id, store_id, field, target_id
     * @param bool $images false = never attach the image (the provider answered without looking at one before)
     * @return array{value:string,name:string,provider:string,model:string,agent:string,vision:bool,image_sent:bool}
     * @throws AiException codes of AiService, plus not_found (entity or image gone) and bad_response (nothing usable)
     */
    public function draft(array $row, bool $images = true): array
    {
        $type = (string)$row['entity_type'];
        $field = (string)$row['field'];
        $id = (int)$row['entity_id'];
        if (!in_array($type, DraftQueue::FIELDS[$field] ?? [], true)) {
            throw new AiException('not_found', __('Unknown request.'));
        }
        [$provider, $model] = $this->pick();
        $agent = $this->agents()[0];
        $store = $this->store((int)$row['store_id']);
        $locale = $this->locale($store->getId());
        $context = $this->draftContext($type, $id, $field, (int)$store->getId());
        if ($context['name'] === '') {
            throw new AiException('not_found', __('The item no longer exists.'));
        }
        $in = ['type' => $type, 'field' => $field, 'agent' => $agent, 'context' => $context, 'locale' => $locale,
            'language' => $this->language($locale, 'en')];
        $sid = (int)$store->getId();
        $uris = [];
        $files = [];
        if ($field === 'image_alt') {
            $all = $this->images->images($id, (int)$row['store_id']);
            $n = array_search((int)$row['target_id'], array_column($all, 'value_id'), true);
            if ($n === false) {
                throw new AiException('not_found', __('The image is no longer in the gallery.'));
            }
            $uri = $images ? $this->images->dataUri($all[$n]['file']) : null;
            if ($uri !== null) {
                $uris[] = $uri;
                $files[] = $all[$n]['file'];
            }
            $in['image'] = ['n' => $n + 1, 'total' => count($all), 'attached' => $uris !== []];
        }
        if ($field === 'description') {
            $in['template'] = $this->config->aiDescriptionTemplate($type, $sid);
            [$uris, $files] = $this->productImages($id, $sid, $type === 'product' && $images ? $this->config->aiDescriptionImages($sid) : 0);
            $in['images'] = count($uris);
        }
        $meta = ['meta_title' => 'title', 'meta_description' => 'description'][$field] ?? null;
        $prompt = $meta !== null
            ? $this->prompts->prompt($in + ['action' => $meta, 'name' => '', 'current' => array_fill_keys(self::CURRENT, '')])
            : $this->prompts->draft($in);
        $options = ['temperature' => 0.7, 'reasoning' => $this->config->aiReasoning(),
            'max_tokens' => ['faq' => 2000, 'description' => ($in['template'] ?? '') !== '' ? 3000 : 1500, 'image_alt' => 400][$field] ?? 1000];
        $result = $this->ask($prompt, $provider, $model ?: null, $options, $uris, $files, $sid, function () use ($in): string {
            // The provider or model did not look at the images: ask again without pretending they are attached.
            $in['image']['attached'] = false;
            $in['images'] = 0;
            return $this->prompts->draft($in);
        });
        $vision = $result['vision'];
        $raw = (string)($result['text'] ?? '');
        if ($meta !== null) {
            $key = PromptBuilder::ACTIONS[$meta][0];
            $value = self::parse($raw, [$key], $agent['max_title'], $agent['max_description'])[$key][0] ?? '';
        } else {
            $value = self::json($raw)[['image_alt' => 'alt'][$field] ?? $field] ?? '';
        }
        $value = DraftApplier::clean($field, $value);
        if ($value === '') {
            throw new AiException('bad_response', __('The model did not return usable suggestions. Try again or pick another model.'));
        }
        return ['value' => $value, 'name' => $context['name'], 'provider' => $provider, 'model' => $model,
            'agent' => (string)$agent['name'], 'vision' => $vision, 'image_sent' => $uris !== []];
    }

    /**
     * The first $want readable enabled gallery images of a product in the store view, in gallery order (the main
     * image first), as data URIs, with their files.
     *
     * @param int $id
     * @param int $sid
     * @param int $want 0 = none
     * @return array{0:list<string>,1:list<string>} data URIs, files
     */
    private function productImages(int $id, int $sid, int $want): array
    {
        $uris = [];
        $files = [];
        foreach ($want > 0 ? $this->images->images($id, $sid) : [] as $image) {
            if (count($uris) >= $want) {
                break;
            }
            $uri = $this->images->dataUri($image['file']);
            if ($uri !== null) {
                $uris[] = $uri;
                $files[] = $image['file'];
            }
        }
        return [$uris, $files];
    }

    /**
     * One call to Main Core with the images as the settings say (links on the public URL, or embedded): links the
     * provider drops are sent again embedded; when the model did not look at the images at all, $textOnly() gives the
     * prompt sent once more without them.
     *
     * @param string $prompt
     * @param string $provider '' = Main Core's default
     * @param string|null $model
     * @param array $options
     * @param list<string> $uris data URIs
     * @param list<string> $files their files
     * @param int $sid
     * @param callable():string $textOnly
     * @return array{text:string,vision:bool}
     * @throws AiException
     */
    private function ask(string $prompt, string $provider, ?string $model, array $options, array $uris, array $files, int $sid, callable $textOnly): array
    {
        $provider = $provider !== '' ? $provider : null;
        $withImages = static fn (array $list): array => $list ? ['images' => $list] : [];
        $detail = $uris ? ['image_detail' => $this->config->aiImageDetail($sid)] : [];
        $links = $uris && $this->config->aiImageMode($sid) === 'link'
            ? array_map(fn ($f) => $this->images->publicUrl($f, $sid, $this->config->aiExportBaseUrl($sid)), $files) : [];
        // Links: Main Core sends the embedded copies itself when the provider refuses the URLs (HTTP 4xx).
        $result = $this->ai->generate(self::CALLER, $prompt, $provider, $model, $options + $detail
            + ($links ? ['images' => $links, 'image_fallback' => $uris] : $withImages($uris)));
        $vision = (bool)($result['vision'] ?? false);
        if ($links && !$vision) {
            // The links were dropped without an error (vision false): the same images embedded.
            $result = $this->ai->generate(self::CALLER, $prompt, $provider, $model, $options + $detail + $withImages($uris));
            $vision = (bool)($result['vision'] ?? false);
        }
        if ($uris && !$vision) {
            $result = $this->ai->generate(self::CALLER, $textOnly(), $provider, $model, $options);
        }
        return ['text' => (string)($result['text'] ?? ''), 'vision' => $vision];
    }

    /**
     * Runs $fn in the frontend environment of store view $storeId (0 = the default store view): option texts and
     * __()-based labels (Yes/No, source models) come in its language, also in cron, where nothing else loads them. The
     * drafts worker wraps each store view's drafts in one call (Cron\AiDrafts). Inside an emulation that is already
     * running (that one, or any caller's) $fn just runs: Magento does not nest emulations, and stopping here would end
     * the outer one. PromptBuilder still switches the locale to the draft's store view then.
     *
     * @param int $storeId
     * @param callable():mixed $fn
     * @return mixed what $fn returns
     */
    public function inStoreView(int $storeId, callable $fn): mixed
    {
        if ($this->emulating()) {
            return $fn();
        }
        $this->emulation->startEnvironmentEmulation((int)$this->store($storeId)->getId(), Area::AREA_FRONTEND, true);
        try {
            return $fn();
        } finally {
            $this->emulation->stopEnvironmentEmulation();
        }
    }

    /**
     * What a draft's prompt says about the entity, read in the store view's frontend environment (inStoreView()).
     *
     * @param string $type
     * @param int $id
     * @param string $field
     * @param int $storeId
     * @return array PromptBuilder::context(), plus products / generic_faq for the fields that use them
     */
    public function draftContext(string $type, int $id, string $field, int $storeId): array
    {
        return $this->inStoreView($storeId, function () use ($type, $id, $field, $storeId): array {
            $context = $this->prompts->context($type, $id, $storeId);
            if ($context['name'] !== '' && $type === 'category' && ($field === 'faq' || $field === 'description')) {
                $context['products'] = $this->prompts->categoryProducts($id, $storeId);
            }
            if ($context['name'] !== '' && $field === 'faq') {
                $context['generic_faq'] = $this->prompts->genericQuestions($this->config->faqGenericBlock($storeId), $storeId);
            }
            return $context;
        });
    }

    /**
     * Whether a store emulation is running. Emulation has no public check, so its private state is read.
     *
     * @return bool
     */
    private function emulating(): bool
    {
        // ponytail: reads Emulation's private $initialEnvironmentInfo; switch to a public check if Magento adds one.
        return (bool)\Closure::bind(fn (): bool => $this->initialEnvironmentInfo !== null, $this->emulation, Emulation::class)();
    }

    /**
     * The JSON object in a model answer (code fences and text around it ignored).
     *
     * @param string $raw
     * @return array|null
     */
    public static function json(string $raw): ?array
    {
        $raw = (string)preg_replace('/```[a-z]*/i', '', $raw);
        $start = strpos($raw, '{');
        $end = strrpos($raw, '}');
        $data = $start !== false && $end !== false && $end > $start ? json_decode(substr($raw, $start, $end - $start + 1), true) : null;
        return is_array($data) ? $data : null;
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
        $data = self::json($raw);
        if ($data === null) {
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
     * Provider and model for background drafts: SeoLite's settings when that provider is connected, else Main Core's
     * default provider and its default model.
     *
     * @return array{0:string,1:string}
     * @throws AiException
     */
    private function pick(): array
    {
        $connected = array_column(array_filter($this->ai->listProviders(), static fn ($p) => $p['enabled'] && $p['connected']), 'code');
        $provider = $this->config->aiProvider();
        $model = $this->config->aiModel();
        if (!in_array($provider, $connected, true)) {
            $provider = (string)$this->aiSettings->defaultProvider();
            $model = '';
        }
        if (!in_array($provider, $connected, true)) {
            throw new AiException('not_connected', __('No AI provider is connected.'));
        }
        return [$provider, $model !== '' ? $model : (string)$this->aiSettings->defaultModel($provider)];
    }

    /**
     * Agents from the settings with the limits made numeric; a single default one when none is set.
     *
     * @return list<array{name:string,instructions:string,tone:string,max_title:int,max_description:int}>
     */
    public function agents(): array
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
     * The /llms.txt summary of a store view: one or two plain sentences in its language, from its current llms.txt.
     *
     * @param int $storeId
     * @param string $llmsTxt the store view's current /llms.txt
     * @return string
     * @throws AiException
     */
    public function llmsSummary(int $storeId, string $llmsTxt): string
    {
        [$provider, $model] = $this->pick();
        $language = $this->language($this->locale($storeId), 'en');
        $prompt = "Below is the llms.txt file of an online store (a Markdown guide for AI assistants).\n"
            . "Write its summary line: one or two sentences, at most 300 characters, in $language, saying who the store is, "
            . "what it sells and to whom. Plain text only: no Markdown, no quotes, no line breaks, no marketing superlatives, "
            . "nothing that is not in the file. Answer with the summary and nothing else.\n\n---\n" . mb_substr($llmsTxt, 0, 12000);
        $text = $this->ai->generateText(self::CALLER, $prompt, $provider, $model ?: null,
            ['temperature' => 0.4, 'max_tokens' => 400, 'reasoning' => $this->config->aiReasoning()]);
        $text = trim((string)preg_replace('/\s+/u', ' ', trim($text, " \t\n\r\"'«»„”")));
        if ($text === '') {
            throw new AiException('bad_response', __('The model returned no text. Reasoning models can spend the whole budget thinking: choose a non-reasoning model in the AI card or in SeoLite settings.'));
        }
        return $text;
    }

    /**
     * @param int|string $storeId
     * @return string e.g. ro_RO
     */
    public function locale($storeId): string
    {
        return (string)($this->scopeConfig->getValue('general/locale/code', ScopeInterface::SCOPE_STORE, $storeId) ?: 'en_US');
    }

    /**
     * @param string $locale
     * @param string|null $in language to name it in; null = its own
     * @return string
     */
    public function language(string $locale, ?string $in = null): string
    {
        $name = class_exists(\Locale::class) ? \Locale::getDisplayLanguage($locale, $in ?? $locale) : '';
        return $name !== '' ? mb_strtoupper(mb_substr($name, 0, 1)) . mb_substr($name, 1) : $locale;
    }
}
