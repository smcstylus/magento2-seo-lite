<?php
/**
 * SMCstylus_SeoLite – the "SMCstylus SEO" panel inside a classic (non UI component) admin form.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Block\Adminhtml;

use Magento\Backend\Block\Template;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Data\Form\Element\Renderer\RendererInterface;
use SMCstylus\SeoLite\Ui\PanelBuilder;

/**
 * Renders the same JS panel the UI component forms use, from the same PanelBuilder meta, as a form element renderer.
 * The fields are real inputs inside the host <form>: each one is named after its data scope below "data"
 * (post.meta_title -> post[meta_title], smc_seolite.og_title -> smc_seolite[og_title]), so the host's own save reads
 * its fields and SeoLite reads smc_seolite.
 */
class Panel extends Template implements RendererInterface
{
    public const NAME = 'smc_seolite_panel';
    private const PROVIDER = 'smc_seolite_provider';
    /** formElement => JS component, as Magento_Ui's definition.xml maps them. */
    private const COMPONENTS = [
        'input' => 'Magento_Ui/js/form/element/abstract',
        'textarea' => 'Magento_Ui/js/form/element/textarea',
        'select' => 'Magento_Ui/js/form/element/select',
        'hidden' => 'Magento_Ui/js/form/element/abstract',
    ];

    /** @var string */
    protected $_template = 'SMCstylus_SeoLite::panel.phtml';

    /**
     * @param array $panel panel component config (PanelBuilder::panel())
     * @param array<string,array> $children field meta (arguments.data.config), data scopes relative to "data"
     * @param array $data provider data below "data"
     * @return $this
     */
    public function setPanel(array $panel, array $children, array $data): self
    {
        $nodes = [];
        foreach ($children as $name => $child) {
            $config = $child['arguments']['data']['config'];
            $scope = $config['dataScope'];
            $component = $config['component'] ?? self::COMPONENTS[$config['formElement']];
            unset($config['dataScope'], $config['component'], $config['componentType'], $config['formElement']);
            $nodes[$name] = [
                'component' => $component,
                'dataScope' => $scope,
                'provider' => self::PROVIDER,
                'config' => PanelBuilder::noTmpl($config) + ['template' => 'ui/form/field'],
            ];
        }
        // No live name source here (the host's name input is not a component); always rendered so its inputs post.
        unset($panel['imports']);
        $panel['opened'] = true;
        return $this->setData('js_layout', ['components' => [
            self::PROVIDER => ['component' => 'Magento_Ui/js/form/provider', 'config' => ['data' => $data]],
            self::NAME => [
                'component' => PanelBuilder::COMPONENT,
                'dataScope' => 'data',
                'provider' => self::PROVIDER,
                'config' => $panel,
                'children' => $nodes,
            ],
        ]]);
    }

    /**
     * @inheritdoc
     */
    public function getJsLayout()
    {
        return (string)json_encode($this->getData('js_layout') ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    }

    /**
     * @inheritdoc
     */
    public function render(AbstractElement $element)
    {
        return $this->toHtml();
    }
}
