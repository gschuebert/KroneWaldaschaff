<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

// No direct access to this file
defined('ABSPATH') or die('No script kiddies please!');

JText::script('VCM_N_ITEMS');
JText::script('VCM_N_ITEMS_1');
JText::script('VCMBCAHLANGUAGES');
JText::script('VCMMENUTACSTATUS');
JText::script('JSEARCH_FILTER_CLEAR');

?>

<div class="vcm-params-wrap-search-bar">
    <input type="text" placeholder="<?php echo $this->escape(JText::_('JSEARCH_FILTER_SUBMIT')); ?>" id="search-templates-input" />
    <a href="javascript:void(0)" id="search-filters-handle"><?php VikBookingIcons::e('sliders-h'); ?></a>
</div>

<script>
    (function($, w) {
        'use strict';

        /**
         * Templates filters helper class.
         */
        w['VCMTemplatesFilters'] = class VCMTemplatesFilters {
            /**
             * Singleton access.
             *
             * @return  VCMTemplatesFilters
             */
            static getInstance() {
                if (VCMTemplatesFilters.instance === undefined) {
                    VCMTemplatesFilters.instance = new VCMTemplatesFilters();
                }

                return VCMTemplatesFilters.instance;
            }
            /**
             * Initializes the filters from the local storage.
             */
            constructor() {
                this.filters = {};

                if (typeof localStorage !== 'undefined') {
                    try {
                        // load current filters from local storage
                        this.filters = JSON.parse(localStorage.getItem('messaging_templates_filters')) || {};
                    } catch (err) {
                        // do nothing on failure
                    }
                }
            }

            /**
             * Changes the value for the specified filter.
             * Automatically saves the filters onto the local storage.
             * 
             * @param   string  key
             * @param   mixed   value
             * 
             * @return  self
             */
            change(key, value) {
                this.filters[key] = value;
                this.commit();

                return this;
            }

            /**
             * Returns the value for the specified filter.
             * 
             * @param   string  key
             * @param   mixed   def
             * 
             * @return  mixed
             */
            get(key, def) {
                return this.filters.hasOwnProperty(key) ? this.filters[key] : def;
            }

            /**
             * Clears all the filters currently set.
             * 
             * @return  self
             */
            reset() {
                this.filters = {};
                this.commit();

                return this;
            }

            /**
             * Checks whether there's at least a filter set.
             * 
             * @return  bool
             */
            hasFilters() {
                for (let [k, v] of Object.entries(this.filters)) {
                    if ((Array.isArray(v) && v.length) || (!Array.isArray(v) && v !== '')) {
                        return true;
                    }
                }

                return false;
            }

            /**
             * Saves the filters into the local storage.
             * 
             * @return  void
             */
            commit() {
                if (typeof localStorage !== 'undefined') {
                    localStorage.setItem('messaging_templates_filters', JSON.stringify(this.filters));
                }
            }
        }

        // construct the global filters object
        const tmplFilters = VCMTemplatesFilters.getInstance();

        VBOCore.DOMLoaded(() => {

            /**
             * Implement search filters.
             */
            document.addEventListener('templates.search', (event) => {
                // update the filters with the specified details
                for (let [k, v] of Object.entries(event?.detail || {})) {
                    tmplFilters.change(k, v);
                }

                // prepare filters
                const activeAccounts = tmplFilters.get('accounts', []);
                const searchKeywords = tmplFilters.get('search', '').toLowerCase().replace(/[-_]+/g, ' ');
                const selectedLanguages = tmplFilters.get('languages', []);
                const selectedStatuses = tmplFilters.get('statuses', []);

                // helper function used to check whether a template matches the current filters
                const isEligible = (template) => {
                    // get template account ID
                    const accountId = template.getAttribute('data-wa-acc-id');

                    // make sure the account of this template is currently selected
                    if (activeAccounts.length && !activeAccounts.some(a => a.account == accountId)) {
                        return false;
                    }

                    if (searchKeywords) {
                        // get template name and ID
                        const tmplName = (template.getAttribute('data-wa-tpl-name') || '').toLowerCase().replace(/[-_]+/g, ' ');
                        const tmplId = (template.getAttribute('data-wa-tpl-id') || '').toLowerCase();

                        // make sure the specific keywords are contained within the template name or ID
                        if (tmplName.indexOf(searchKeywords) == -1 && tmplId.indexOf(searchKeywords) == -1) {
                            return false;
                        }
                    }

                    // get template language tag
                    const langtag = (template.getAttribute('data-wa-tpl-lang') || '');

                    // make sure the template language is supported
                    if (selectedLanguages.length && !selectedLanguages.includes(langtag)) {
                        return false;
                    }

                    // get template status code
                    const status = (template.getAttribute('data-wa-tpl-status') || '');

                    // make sure the template status is supported
                    if (selectedStatuses.length && !selectedStatuses.includes(status)) {
                        return false;
                    }

                    // template eligible
                    return true;
                }

                let count = 0;

                // iterate all template groups
                document.querySelectorAll('.vcm-macc-configs-list .vcm-wa-tpl-group-wrap').forEach((group) => {
                    let groupFound = false;

                    // iterate the templates one by one
                    group.querySelectorAll('.vcm-wa-tpl-conf-wrap').forEach((template) => {
                        if (isEligible(template)) {
                            // show template
                            template.style.display = '';
                            count++;
                            groupFound = true;
                        } else {
                            // hide template
                            template.style.display = 'none';
                        }
                    });

                    // toggle group visibility depending on the eligible templates
                    if (groupFound) {
                        group.style.display = '';
                    } else {
                        group.style.display = 'none';
                    }
                });

                // re-count the number of matching templates
                document.getElementById('eligible-templates-count').innerText = Joomla.JText._(count == 1 ? 'VCM_N_ITEMS_1' : 'VCM_N_ITEMS').replace(/%d/, count);

                if (count) {
                    // show counter and hide "no results" warning
                    document.getElementById('no-eligible-templates').style.display = 'none';
                    document.getElementById('eligible-templates-count').style.display  = '';
                } else {
                    // hide counter and show "no results" warning
                    document.getElementById('no-eligible-templates').style.display = '';
                    document.getElementById('eligible-templates-count').style.display  = 'none';
                }
            });

            /**
             * Trigger search after typing something on the search bar.
             */
            document.getElementById('search-templates-input').addEventListener('keyup', (event) => {
                // commit changes and apply new filters
                VBOCore.emitEvent('templates.search', {search: event.target.value});
            });

            let buttons = [];

            // add languages button group
            buttons.push({
                text: Joomla.JText._('VCMBCAHLANGUAGES'),
                class: 'btngroup',
                disabled: true,
            });

            const languages = <?php echo json_encode(array_values($this->knownLanguages)); ?>;

            // add filter to search by language
            languages.forEach((language) => {
                // use only the regional part of the langtag
                const tag = language.tag.split('-')[0];

                buttons.push({
                    text: language.name,
                    lang: tag,
                    icon: function() {
                        return tmplFilters.get('languages', []).includes(tag) ? 'fas fa-check' : '';
                    },
                    action: function() {
                        let languages = tmplFilters.get('languages', []);

                        // check whether the language was already selected
                        let indexOf = languages.indexOf(this.lang);

                        if (indexOf === -1) {
                            // add language
                            languages.push(this.lang);
                        } else {
                            // remove language
                            languages.splice(indexOf, 1);
                        }
                        
                        // commit changes and apply new filters
                        VBOCore.emitEvent('templates.search', {languages: languages});
                    },
                });
            });

            // add statuses button group
            buttons.push({
                text: Joomla.JText._('VCMMENUTACSTATUS'),
                class: 'btngroup',
                disabled: true,
            });

            // add filter to search by status
            ['APPROVED', 'PENDING', 'PAUSED', 'REJECTED', 'DISABLED', 'IN_APPEAL'].forEach((status) => {
                buttons.push({
                    text: status.substr(0, 1) + status.replace(/_/g, ' ').substr(1).toLowerCase(),
                    status: status,
                    icon: function() {
                        return tmplFilters.get('statuses', []).includes(status) ? 'fas fa-check' : '';
                    },
                    action: function() {
                        let statuses = tmplFilters.get('statuses', []);

                        // check whether the status was already selected
                        let indexOf = statuses.indexOf(this.status);
                        
                        if (indexOf === -1) {
                            // add status
                            statuses.push(this.status);
                        } else {
                            // remove status
                            statuses.splice(indexOf, 1);
                        }

                        // commit changes and apply new filters
                        VBOCore.emitEvent('templates.search', {statuses: statuses});
                    },
                });
            });

            // add separator to last button
            buttons[buttons.length - 1].separator = true;

            // add button to clear the filters
            buttons.push({
                text: Joomla.JText._('JSEARCH_FILTER_CLEAR'),
                icon: '<?php echo VikBookingIcons::i('broom'); ?>',
                visible: () => {
                    return tmplFilters.hasFilters();
                },
                action: function() {
                    // reset filters
                    tmplFilters.reset();

                    // clear search input
                    document.getElementById('search-templates-input').value = '';

                    // restore all active accounts
                    setSelectedMessagingAccounts([]);

                    // trigger search event to refresh eligible templates
                    VBOCore.emitEvent('templates.search');
                },
            });

            /**
             * Configure filters context menu.
             */
            $('#search-filters-handle').vboContextMenu({
                class: 'vcm-dropdown-cxmenu',
                buttons: buttons,
            });

            // restore search filter
            if (tmplFilters.get('search')) {
                document.getElementById('search-templates-input').value = tmplFilters.get('search');
            }

            // restore selected accounts
            if (Array.isArray(tmplFilters.get('accounts', null))) {
                w.setSelectedMessagingAccounts(tmplFilters.get('accounts'));
            }

            if (tmplFilters.hasFilters()) {
                VBOCore.emitEvent('templates.search');
            }
        });
    })(jQuery, window);
</script>