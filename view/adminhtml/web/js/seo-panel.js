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
    'mage/translate'
], function ($, Fieldset, ko, $t) {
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
        };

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
            aiResult: null
        },

        /** @inheritdoc */
        initObservable: function () {
            this._super().observe('entityName previewMode aiProvider aiModel aiAgent aiReasoning aiBusy aiError aiResult');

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

                self.aiResult({
                    info: r.agent + ', ' + (self.aiModelLabel() || r.model),
                    sections: Object.keys(AI_FIELDS).filter(function (k) {
                        return r.suggestions[k];
                    }).map(function (k) {
                        var def = AI_FIELDS[k],
                            max = typeof def.max === 'number' ? def.max : r.limits[def.max];

                        return {
                            label: $t(def.label),
                            field: def.field,
                            items: r.suggestions[k].map(function (text) {
                                return {text: text, len: text.length, max: max, cls: text.length > max ? 'r' : 'g'};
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
                return;
            }

            if (typeof f.isUseDefault === 'function' && f.isUseDefault()) {
                f.isUseDefault(false);
            }

            f.value(text);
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
