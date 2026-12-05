/**
 * SMCstylus_SeoLite – the "SMCstylus SEO" panel: a fieldset that lays its fields out in cards and computes the
 * header, the scores and the previews live from them. Shared by every host form (product, category, CMS, Blog).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */
define([
    'jquery',
    'Magento_Ui/js/form/components/fieldset',
    'ko',
    'uiRegistry',
    'mage/translate',
    'Magento_Ui/js/modal/modal'
], function ($, Fieldset, ko, registry, $t) {
    'use strict';

    var TITLE_MAX = 60,
        DESC_MAX = 160,
        /** Answer key => form field it fills, heading, limit. */
        AI_FIELDS = {
            titles: {field: 'meta_title', label: 'SEO title', max: 'max_title'},
            descriptions: {field: 'meta_description', label: 'Meta description', max: 'max_description'},
            keyphrases: {field: 'smc_keyphrase', label: 'Focus keyphrase', max: 80},
            og_titles: {field: 'smc_og_title', label: 'Open Graph title', max: 'max_title'},
            og_descriptions: {field: 'smc_og_description', label: 'Open Graph description', max: 'max_description'}
        },
        /** Content answer key => product form field (same index) and heading. */
        CONTENT_FIELDS = {
            name: {field: 'name', label: 'Product name'},
            description: {field: 'description', label: 'Description'},
            short_description: {field: 'short_description', label: 'Short description'}
        },
        /** "Generate AI prompt" answer key => SEO panel field. */
        PROMPT_META = {
            meta_title: 'meta_title',
            meta_description: 'meta_description',
            keyphrase: 'smc_keyphrase',
            og_title: 'smc_og_title',
            og_description: 'smc_og_description'
        },
        TEMPLATE_MODES = ['none', 'template', 'adapt', 'keep'],
        /** How long a button shows its done state, and how long the target field flashes (ms). */
        DONE_MS = 2000,
        FLASH_MS = 1200;

    /** localStorage, which a private window or blocked site data may refuse. */
    function stored(key, value) {
        try {
            if (value === undefined) {
                return window.localStorage.getItem(key);
            }

            window.localStorage.setItem(key, value);
        } catch (e) {
            // Not remembered: the switch just starts off next time.
        }

        return null;
    }

    /**
     * Button feedback: the item shows its done state (put|apply|copy) for a moment.
     *
     * @param {Object} item with observable done
     * @param {String} kind
     */
    function markDone(item, kind) {
        clearTimeout(item.timer);
        item.done(kind);
        item.timer = setTimeout(function () {
            item.done('');
        }, DONE_MS);
    }

    /**
     * Flashes the wrapper of a form field (no scrolling, so several suggestions can be applied in a row).
     *
     * @param {Object} f form field component
     */
    function flash(f) {
        var box = f.uid ? $('#' + f.uid).closest('.admin__field') : $();

        if (!box.length) {
            box = $('.admin__field[data-index="' + f.index + '"]').first();
        }

        if (!box.length) {
            return;
        }

        clearTimeout(box.data('smcFlash'));
        box.removeClass('smc-flash');
        box[0].offsetWidth; // reflow: restarts the animation when it is still running
        box.addClass('smc-flash').data('smcFlash', setTimeout(function () {
            box.removeClass('smc-flash');
        }, FLASH_MS));
    }

    /** Selects the text of an element (the Copy fallback when the clipboard is refused). */
    function selectText(el) {
        var range, sel;

        if (!el) {
            return;
        }

        range = document.createRange();
        range.selectNodeContents(el);
        sel = window.getSelection();
        sel.removeAllRanges();
        sel.addRange(range);
    }

    function escapeHtml(text) {
        return String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    /**
     * Puts HTML in a Page Builder field the way Page Builder stores an HTML Code element, then builds the stage
     * again from it (the stage is only read from the value when it is created; left as it was, it would write its
     * old content back into the field on the next change).
     */
    function putPageBuilder(f, html) {
        var value = '<div data-content-type="html" data-appearance="default" data-element="main">' + escapeHtml(html) + '</div>',
            initial = f.initialValue,
            form = registry.get(f.ns + '.' + f.ns),
            old = f.pageBuilder;

        f.value(value);

        if (!f.isComponentInitialized() || !old) {
            return;
        }

        try {
            f.isComponentInitialized(false);
            old.destroy();

            // The form's Save waits for the rendering locks of every stage it registered: forget the destroyed one.
            if (form && Array.isArray(form.pageBuilderInstances)) {
                form.pageBuilderInstances = form.pageBuilderInstances.filter(function (instance) {
                    return instance !== old;
                });
            }
            // initPageBuilder() builds the stage from initialValue; the field keeps its own for "changed" checks.
            f.initialValue = value;
            f.initPageBuilder();
        } finally {
            f.initialValue = initial;
        }
    }

    /**
     * A descendant component by name (the url_key group nests its fields). Reads elems(), so it is reactive.
     */
    function find(elems, name) {
        var i, found;

        for (i = 0; i < elems.length; i++) {
            if (elems[i].index === name) {
                return elems[i];
            }

            if (typeof elems[i].elems === 'function') {
                found = find(elems[i].elems(), name);

                if (found) {
                    return found;
                }
            }
        }

        return null;
    }

    /** Lower case, no diacritics: "Marmură" matches "marmura" in a URL key. */
    function norm(text) {
        return String(text || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    }

    function words(text) {
        return norm(text).split(/[^a-z0-9]+/).filter(function (w) {
            return w.length > 2;
        });
    }

    /** Cut at a word boundary like Google does. */
    function cut(text, max) {
        var part;

        text = String(text || '').trim();

        if (text.length <= max) {
            return text;
        }

        part = text.slice(0, max - 3);

        return part.slice(0, part.lastIndexOf(' ') > 0 ? part.lastIndexOf(' ') : part.length) + ' ...';
    }

    /** Empty (automatic), a path or a URL on this host: fine; another host or not a URL: worth a look. */
    function canonicalTone(url, host) {
        var m;

        if (!url || (url.charAt(0) === '/' && url.charAt(1) !== '/')) {
            return 'g';
        }

        m = /^https?:\/\/([^\/?#\s]+)/i.exec(url);

        return m && m[1].toLowerCase() === String(host).toLowerCase() ? 'g' : 'a';
    }

    function tone(pct) {
        return pct >= 80 ? 'g' : pct >= 50 ? 'a' : 'r';
    }

    /** Length score: full inside [min, max], proportional below, minus 3.5 points per character above. */
    function lengthPct(len, min, max) {
        if (!len) {
            return 0;
        }

        if (len > max) {
            return Math.max(0, Math.round(100 - (len - max) * 3.5));
        }

        return len < min ? Math.round(len / min * 100) : 100;
    }

    return Fieldset.extend({
        defaults: {
            template: 'SMCstylus_SeoLite/seo-panel',
            panel: {},
            entityName: '',
            previewMode: 'desktop',
            aiProvider: '',
            aiModel: '',
            aiAgent: 0,
            aiReasoning: 'off',
            aiBusy: false,
            aiError: '',
            aiResult: null,
            aiWarnings: [],
            aiMetaWarnings: [],
            aiStatus: '',
            contentResult: null,
            tplMeta: false,
            tplMode: 'none',
            promptFields: ['meta_title', 'meta_description', 'keyphrase', 'social', 'name', 'description', 'short_description'],
            promptMode: 'none',
            promptWarnings: [],
            promptText: '',
            promptAnswer: '',
            promptError: '',
            promptCopied: '',
            promptApplied: ''
        },

        /** @inheritdoc */
        initObservable: function () {
            this._super().observe('entityName previewMode aiProvider aiModel aiAgent aiReasoning aiBusy aiError aiResult ' +
                'aiWarnings aiMetaWarnings aiStatus contentResult tplMeta tplMode promptFields promptMode promptWarnings promptText promptAnswer promptError promptCopied promptApplied');

            return this;
        },

        /** @inheritdoc */
        initialize: function () {
            this._super();
            this.state = ko.pureComputed(this.compute, this);
            this.initAi();

            return this;
        },

        /** Starting provider, model and agent of the AI card (chosen on the server from the settings). */
        initAi: function () {
            var ai = this.panel.ai,
                self = this;

            // Starts with the selected model only; the list comes from the server when the card opens.
            this.aiModels = ko.observableArray(ai && ai.model ? [{id: ai.model, label: ai.model}] : []);
            this.aiThinking = [{id: 'off', name: $t('Off')}, {id: 'low', name: $t('Low')}, {id: 'default', name: $t('Model default')}];
            this.aiAgents = ai && ai.agents ? ai.agents.map(function (name, i) {
                return {i: i, name: name};
            }) : [];
            // Radio group of the 4 template modes; the name ties the radios of one group together.
            this.modes = [
                {key: 'none', label: $t('No template')},
                {key: 'template', label: $t('Template')},
                {key: 'adapt', label: $t('Template + adapt current content')},
                {key: 'keep', label: $t('Template + keep current content')}
            ];
            this.modeName = 'smc-tpl-' + this.name;
            this.promptModeName = 'smc-ptpl-' + this.name;
            this.promptGroups = {
                meta: [{key: 'meta_title', label: $t('Title')}, {key: 'meta_description', label: $t('Description')},
                    {key: 'keyphrase', label: $t('Keyphrase')}, {key: 'social', label: $t('Social')}],
                content: [{key: 'name', label: $t('Title')}, {key: 'description', label: $t('Description')},
                    {key: 'short_description', label: $t('Short description')}]
            };
            this.initSwitches();

            if (!ai || !ai.on) {
                return;
            }

            this.aiProvider(ai.provider);
            this.aiReasoning(ai.reasoning);
            this.aiModel(ai.model);
            this.aiProvider.subscribe(function () {
                self.aiLoadModels();
            });
            // The first time the panel opens (or at once when it starts open).
            if (this.opened()) {
                this.aiLoadModels();
            } else {
                this.opened.subscribe(function (open) {
                    if (open && !self.aiModelsLoaded) {
                        self.aiLoadModels();
                    }
                });
            }
        },

        /**
         * Fetches the models of the selected provider (stored list on the server side, refreshed when stale).
         *
         */
        aiLoadModels: function () {
            var ai = this.panel.ai,
                self = this;

            this.aiModelsLoaded = true;
            $.ajax({
                url: ai.modelsUrl,
                type: 'POST',
                dataType: 'json',
                data: {form_key: window.FORM_KEY, type: ai.type, provider: this.aiProvider()}
            }).done(function (r) {
                if (!r || !r.ok) {
                    self.aiError(r && r.error ? r.error : $t('The model list could not be loaded.'));

                    return;
                }

                self.aiModels(r.models);

                if (!r.models.some(function (m) { return m.id === self.aiModel(); })) {
                    self.aiModel(r.models.length ? r.models[0].id : '');
                } else {
                    self.aiModel.valueHasMutated();
                }
            }).fail(function () {
                self.aiError($t('The model list could not be loaded.'));
            });
        },

        /**
         * One AI request; the answer fills aiResult, nothing is saved.
         *
         * @param {String} action all|title|description|keyphrase|social|improve|variants
         */
        aiGenerate: function (action) {
            var ai = this.panel.ai,
                self = this;

            if (this.aiBusy()) {
                return;
            }

            this.aiBusy(true);
            this.aiError('');
            this.aiStatus('');
            this.aiWarnings([]);
            this.aiMetaWarnings([]);
            $.ajax({
                url: ai.url,
                type: 'POST',
                dataType: 'json',
                data: {
                    form_key: window.FORM_KEY,
                    type: ai.type,
                    id: ai.id,
                    store: ai.store,
                    ai_action: action,
                    provider: this.aiProvider(),
                    model: this.aiModel(),
                    agent: this.aiAgent(),
                    reasoning: this.aiReasoning(),
                    template: ai.product && this.tplMeta() ? 1 : 0,
                    name: String(this.entityName() || this.panel.name || ''),
                    current: {
                        title: this.val('meta_title'),
                        description: this.val('meta_description'),
                        keyphrase: this.val('smc_keyphrase'),
                        og_title: this.val('smc_og_title'),
                        og_description: this.val('smc_og_description')
                    }
                }
            }).done(function (r) {
                if (!r || !r.ok) {
                    self.aiResult(null);
                    self.aiError(r && r.error ? r.error : $t('The suggestions could not be generated.'));

                    return;
                }

                self.aiMetaWarnings(r.warnings || []);
                self.aiResult({
                    info: r.agent + ', ' + (self.aiModelLabel() || r.model),
                    source: ai.product ? r.source : '',
                    sections: Object.keys(AI_FIELDS).filter(function (k) {
                        return r.suggestions[k];
                    }).map(function (k) {
                        var def = AI_FIELDS[k],
                            max = typeof def.max === 'number' ? def.max : r.limits[def.max];

                        return {
                            label: $t(def.label),
                            field: def.field,
                            items: r.suggestions[k].map(function (text) {
                                return {text: text, len: text.length, max: max, cls: text.length > max ? 'r' : 'g',
                                    done: ko.observable(''), inField: ko.observable(false)};
                            })
                        };
                    })
                });
            }).fail(function () {
                self.aiResult(null);
                self.aiError($t('The suggestions could not be generated.'));
            }).always(function () {
                self.aiBusy(false);
            });
        },

        /**
         * The Metadata "Use template" switch and the Content template mode, remembered per admin user in this
         * browser (default off / none). The first version stored a Content switch: on = Template.
         */
        initSwitches: function () {
            // ponytail: the user is read from the admin header (username); a missing header shares one key.
            var user = $.trim($('.admin__action-dropdown-text .admin-user-account-text').first().text()),
                modeKey = 'smc-seolite:tplMode:' + user,
                mode = stored(modeKey),
                self = this;

            ['tplMeta'].forEach(function (name) {
                var key = 'smc-seolite:' + name + ':' + user;

                self[name](stored(key) === '1');
                self[name].subscribe(function (on) {
                    stored(key, on ? '1' : '0');
                });
            });

            if (TEMPLATE_MODES.indexOf(mode) === -1) {
                mode = stored('smc-seolite:tplContent:' + user) === '1' ? 'template' : 'none';
            }

            this.tplMode(mode);
            this.tplMode.subscribe(function (value) {
                stored(modeKey, value);
            });
        },

        /**
         * The product form field of a Content item, found by data scope: the index "name" is also used by the
         * product grids of the form (related, upsell...).
         *
         * @param {String} field name|description|short_description
         * @returns {Object|null}
         */
        productField: function (field) {
            var f = registry.get({ns: this.ns, dataScope: 'data.product.' + CONTENT_FIELDS[field].field});

            return f && typeof f.value === 'function' ? f : null;
        },

        /**
         * The form's current text per Content field (unsaved edits included), for the adapt and keep modes only.
         *
         * @param {String} mode none|template|adapt|keep
         * @returns {Object}
         */
        currentTexts: function (mode) {
            var out = {},
                self = this;

            if (mode !== 'adapt' && mode !== 'keep') {
                return out;
            }

            Object.keys(CONTENT_FIELDS).forEach(function (k) {
                var f = self.productField(k),
                    v = f ? f.value() : '';

                out[k] = v === null || v === undefined ? '' : String(v);
            });

            return out;
        },

        /**
         * One Content request (product name, description, short description); the answer is shown with Put in
         * field, Copy and Again, nothing is saved. A single field replaces only its own item of the shown result.
         *
         * @param {String} action all|name|description|short_description
         */
        aiContent: function (action) {
            var ai = this.panel.ai,
                self = this;

            if (this.aiBusy()) {
                return;
            }

            this.aiBusy(true);
            this.aiError('');
            this.aiWarnings([]);
            this.aiStatus('');
            $.ajax({
                url: ai.contentUrl,
                type: 'POST',
                dataType: 'json',
                data: {
                    form_key: window.FORM_KEY,
                    id: ai.id,
                    store: ai.store,
                    ai_action: action,
                    provider: this.aiProvider(),
                    model: this.aiModel(),
                    agent: this.aiAgent(),
                    reasoning: this.aiReasoning(),
                    template_mode: this.tplMode(),
                    current: this.currentTexts(this.tplMode())
                }
            }).done(function (r) {
                var old = self.contentResult(),
                    items;

                if (!r || !r.ok) {
                    self.aiError(r && r.error ? r.error : $t('The suggestions could not be generated.'));

                    return;
                }

                items = Object.keys(CONTENT_FIELDS).map(function (k) {
                    if (r.values[k] !== undefined) {
                        return {field: k, label: $t(CONTENT_FIELDS[k].label), value: r.values[k], isHtml: k !== 'name', source: r.source,
                            done: ko.observable(''), inField: ko.observable(false)};
                    }

                    return action !== 'all' && old ? old.items.filter(function (i) { return i.field === k; })[0] : null;
                }).filter(Boolean);

                self.aiWarnings(r.warnings || []);
                self.contentResult({info: r.agent + ', ' + (self.aiModelLabel() || r.model), items: items});
            }).fail(function () {
                self.aiError($t('The suggestions could not be generated.'));
            }).always(function () {
                self.aiBusy(false);
            });
        },

        /**
         * Fills a product form field (name, description, short_description) with a generated value; a Page Builder
         * field gets it as an HTML Code element. Saving stays the editor's.
         *
         * @param {String} field
         * @param {String} value cleaned on the server (plain text for the name, simple HTML otherwise)
         * @returns {Boolean} false when the field was not found
         */
        aiPut: function (field, value) {
            var f = this.productField(field);

            if (!f) {
                this.aiError($t('The product form field was not found.'));

                return false;
            }

            if (typeof f.isUseDefault === 'function' && f.isUseDefault()) {
                f.isUseDefault(false);
            }

            if (field !== 'name' && typeof f.initPageBuilder === 'function') {
                putPageBuilder(f, value);
            } else {
                f.value(value);
            }

            flash(f);

            return true;
        },

        /**
         * "Put in field" of a Content card: fills the field and confirms it (button, badge, status line).
         *
         * @param {Object} item
         */
        aiPutItem: function (item) {
            if (this.aiPut(item.field, item.value)) {
                this.confirm(item, 'put', item.label);
            }
        },

        /**
         * "Copy" of a Content card; selects the text when the browser refuses the clipboard.
         *
         * @param {Object} item
         * @param {Event} event
         */
        aiCopyItem: function (item, event) {
            var box = $(event.target).closest('.smc-sg').find('.smc-ai-text')[0],
                self = this;

            this.aiCopy(item.value).then(function (done) {
                if (done) {
                    markDone(item, 'copy');
                } else {
                    selectText(box);
                    self.aiStatus($t('Selected: press Ctrl+C to copy.'));
                }
            });
        },

        /**
         * Shows that a value went into a field: the button, the "in field" badge and the status line.
         *
         * @param {Object} item
         * @param {String} kind put|apply
         * @param {String} label heading of the field
         */
        confirm: function (item, kind, label) {
            item.inField(true);
            markDone(item, kind);
            this.aiStatus($t('%1 put in field – press Save to keep it.').replace('%1', label));
        },

        /**
         * Copies a text to the clipboard (a hidden textarea and execCommand where the Clipboard API is missing or
         * refuses).
         *
         * @param {String} text
         * @returns {Promise<Boolean>} false when the browser refused
         */
        aiCopy: function (text) {
            var fallback = function () {
                var area = $('<textarea readonly></textarea>').css({position: 'fixed', top: 0, left: '-9999px'}).val(text),
                    done;

                area.appendTo(document.body)[0].select();

                try {
                    done = document.execCommand('copy');
                } catch (e) {
                    done = false;
                }

                area.remove();

                return done;
            };

            if (navigator.clipboard && window.isSecureContext) {
                return navigator.clipboard.writeText(text).then(function () {
                    return true;
                }, function () {
                    return fallback();
                });
            }

            return Promise.resolve(fallback());
        },

        /** @param {Element} el the hidden modal content of the template */
        aiPromptInit: function (el) {
            this.promptEl = el;
        },

        /** Opens "Generate AI prompt"; its toggle starts as the rows' switches. */
        aiPromptOpen: function () {
            if (!this.promptModal) {
                this.promptModal = $(this.promptEl).modal({
                    title: $t('Generate AI prompt'),
                    type: 'slide',
                    modalClass: 'smc-ai-prompt-modal',
                    buttons: []
                });
            }

            this.promptMode(this.tplMode() === 'none' && this.tplMeta() ? 'template' : this.tplMode());
            this.promptError('');
            this.promptModal.modal('openModal');
        },

        /** Builds the prompt on the server (no AI call) for the ticked fields. */
        aiPromptBuild: function () {
            var ai = this.panel.ai,
                fields = [],
                self = this;

            this.promptFields().forEach(function (k) {
                fields = fields.concat(k === 'social' ? ['og_title', 'og_description'] : [k]);
            });
            this.promptError('');
            this.promptWarnings([]);
            this.promptCopied('');
            this.promptApplied('');
            this.aiBusy(true);
            $.ajax({
                url: ai.promptUrl,
                type: 'POST',
                dataType: 'json',
                data: {
                    form_key: window.FORM_KEY,
                    id: ai.id,
                    store: ai.store,
                    agent: this.aiAgent(),
                    fields: fields,
                    template_mode: this.promptMode(),
                    current: this.currentTexts(this.promptMode())
                }
            }).done(function (r) {
                if (!r || !r.ok) {
                    self.promptError(r && r.error ? r.error : $t('The prompt could not be built.'));

                    return;
                }

                self.promptText(r.text);
            }).fail(function () {
                self.promptError($t('The prompt could not be built.'));
            }).always(function () {
                self.aiBusy(false);
            });
        },

        /** Copies the prompt; selects it when the browser refuses, so Ctrl+C still works. */
        aiPromptCopy: function () {
            var self = this;

            this.aiCopy(this.promptText()).then(function (done) {
                if (!done) {
                    $(self.promptEl).find('.smc-ai-prompt-text').trigger('focus').trigger('select');
                }

                self.promptCopied(done ? $t('Copied.') : $t('Selected: press Ctrl+C to copy.'));
            });
        },

        /** Cleans the pasted answer on the server and fills the SEO and product form fields with it (no save). */
        aiPromptApply: function () {
            var ai = this.panel.ai,
                self = this;

            this.promptError('');
            this.promptWarnings([]);
            this.promptApplied('');
            this.aiBusy(true);
            $.ajax({
                url: ai.promptUrl,
                type: 'POST',
                dataType: 'json',
                data: {form_key: window.FORM_KEY, id: ai.id, store: ai.store, answer: this.promptAnswer()}
            }).done(function (r) {
                if (!r || !r.ok) {
                    self.promptError(r && r.error ? r.error : $t('The answer could not be read.'));

                    return;
                }

                self.promptWarnings(r.warnings || []);
                Object.keys(r.values).forEach(function (k) {
                    if (PROMPT_META[k]) {
                        self.aiApply(PROMPT_META[k], r.values[k]);
                    } else if (CONTENT_FIELDS[k]) {
                        self.aiPut(k, r.values[k]);
                    }
                });
                self.promptApplied($t('Filled: %1').replace('%1', Object.keys(r.values).join(', ')));
            }).fail(function () {
                self.promptError($t('The answer could not be read.'));
            }).always(function () {
                self.aiBusy(false);
            });
        },

        /** @returns {String} label of the selected model */
        aiModelLabel: function () {
            var m = this.aiModels().filter(function (x) {
                return x.id === this.aiModel();
            }, this)[0];

            return m ? m.label : '';
        },

        /**
         * Fills the form field with a suggestion (unticks Use Default first); saving stays the editor's.
         *
         * @param {String} field
         * @param {String} text
         */
        aiApply: function (field, text) {
            var f = this.field(field);

            if (!f) {
                return false;
            }

            if (typeof f.isUseDefault === 'function' && f.isUseDefault()) {
                f.isUseDefault(false);
            }

            f.value(text);
            flash(f);

            return true;
        },

        /**
         * "Apply" of a metadata suggestion: fills the field and confirms it (button, badge, status line).
         *
         * @param {Object} item
         * @param {String} field
         * @param {String} label heading of the field
         */
        aiApplyItem: function (item, field, label) {
            if (this.aiApply(field, item.text)) {
                this.confirm(item, 'apply', label);
            }
        },

        /** Inputs that only post values (store view, the Blog's other store views' meta values). */
        hiddenFields: function () {
            return this.elems().filter(function (e) {
                return String(e.index).indexOf('smc_hidden_') === 0;
            });
        },

        /**
         * Opens the form in the picked store view; unsaved edits are lost, so ask first.
         *
         * @param {Object} data
         * @param {Event} event
         */
        switchStore: function (data, event) {
            var select = event.target;

            if (!window.confirm($t('Open the page in this store view? Changes you did not save are lost.'))) {
                $(select).find('option').each(function () {
                    this.selected = this.defaultSelected;
                });

                return;
            }

            window.location.href = select.value;
        },

        /**
         * @param {String} name
         * @returns {Object|null}
         */
        field: function (name) {
            return find(this.elems(), name);
        },

        /**
         * @param {String} name
         * @returns {*}
         */
        val: function (name) {
            var f = this.field(name),
                v = f && typeof f.value === 'function' ? f.value() : '';

            return v === null || v === undefined ? '' : v;
        },

        /** @param {String} mode */
        setPreview: function (mode) {
            this.previewMode(mode);
        },

        /**
         * Everything the header, scores, checks and previews show, from the current field values.
         *
         * @returns {Object}
         */
        compute: function () {
            var p = this.panel,
                name = String(this.entityName() || p.name || ''),
                title = String(this.val('meta_title')).trim(),
                desc = String(this.val('meta_description')).trim(),
                urlKey = String(this.val(p.urlKey || 'url_key')).trim(),
                kp = String(this.val('smc_keyphrase')).trim(),
                ogTitle = String(this.val('smc_og_title')).trim(),
                ogDesc = String(this.val('smc_og_description')).trim(),
                ogFiles = this.val('smc_og_image'),
                ogImage = ogFiles && ogFiles.length ? ogFiles[0].url : '',
                // Blog: robots is its own meta_robots ("NOINDEX,FOLLOW").
                index = this.val('smc_robots_index') || String(this.val('meta_robots')).split(',')[0] || p.defaultIndex,
                shownTitle = title || name,
                shownDesc = desc || cut(p.content, DESC_MAX),
                url = p.base + p.urlPrefix + urlKey + p.urlSuffix,
                kpNorm = norm(kp),
                places = [title, desc, urlKey.replace(/-/g, ' '), p.content],
                kpFound = kp ? places.filter(function (t) { return norm(t).indexOf(kpNorm) !== -1; }).length : 0,
                nameWords = words(name),
                titleNorm = norm(shownTitle),
                nameFound = nameWords.filter(function (w) { return titleNorm.indexOf(w) !== -1; }).length,
                filled = [title, desc, urlKey, kp, ogTitle].filter(Boolean).length,
                social = [ogTitle || title, ogDesc || desc, ogImage].filter(Boolean).length,
                hreflangRows = (p.hreflang || []).filter(function (r) { return !r.off && r.lang !== 'x-default'; }),
                hreflangOk = hreflangRows.length > 1 && hreflangRows.every(function (r) { return r.url; }),
                scores = [
                    {label: $t('Coverage'), pct: Math.round(filled / 5 * 100), note: filled + ' / 5 ' + $t('filled')},
                    {label: $t('Title'), pct: lengthPct(title.length, 30, TITLE_MAX), note: title.length + ' ' + $t('chars')},
                    {label: $t('Description'), pct: lengthPct(desc.length, 70, DESC_MAX), note: desc.length + ' ' + $t('chars')},
                    {label: $t('Keyphrase'), pct: kp ? Math.round(kpFound / 4 * 100) : 0,
                        note: kp ? kpFound + ' / 4 ' + $t('places') : $t('not set')},
                    {label: $t('Relevance'), pct: nameWords.length ? Math.round(nameFound / nameWords.length * 100) : 0,
                        note: nameFound + ' / ' + nameWords.length + ' ' + $t('name words')},
                    {label: $t('Social'), pct: Math.round(social / 3 * 100), note: social + ' / 3 ' + $t('ready')}
                ];

            scores.forEach(function (s) {
                s.cls = tone(s.pct);
            });

            return {
                name: name,
                index: index,
                scores: scores,
                checks: [
                    {label: $t('Title'), cls: scores[1].cls},
                    {label: $t('Description'), cls: scores[2].cls},
                    {label: $t('Keyphrase'), cls: scores[3].cls},
                    {label: $t('Canonical'), cls: canonicalTone(String(this.val('smc_canonical')).trim(), p.host)},
                    {label: $t('Social'), cls: scores[5].cls},
                    {label: 'hreflang', cls: hreflangOk ? 'g' : 'a'}
                ],
                serp: {
                    url: p.host + (p.urlPrefix + urlKey + p.urlSuffix ? ' › ' + (p.urlPrefix + urlKey + p.urlSuffix).split('/').filter(Boolean).join(' › ') : ''),
                    fullUrl: url,
                    title: cut(shownTitle, TITLE_MAX),
                    desc: cut(shownDesc, DESC_MAX)
                },
                social: {
                    image: ogImage || p.image || p.defaultOg,
                    title: ogTitle || shownTitle,
                    desc: ogDesc || shownDesc
                }
            };
        }
    });
});
