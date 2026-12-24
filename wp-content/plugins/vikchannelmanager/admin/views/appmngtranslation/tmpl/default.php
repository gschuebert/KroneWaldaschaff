<?php
/** 
 * @package     VikChannelManager
 * @subpackage  core
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2026 E4J s.r.l. All Rights Reserved.
 * @license     http://www.gnu.org/licenses/gpl-2.0.html GNU/GPL
 * @link        https://vikwp.com
 */

// No direct access
defined('ABSPATH') or die('No script kiddies please!');

// map the translations by string ID
$map = [];
foreach ($this->languageTranslations as $record) {
    $map[(int) $record->string_id] = $record;
}

// build AJAX save URL
$saveUrl = VikChannelManager::ajaxUrl(VCMFactory::getPlatform()->getUri()->addCSRF('index.php?option=com_vikchannelmanager&task=apptranslations.saveTranslationString'));

// build AJAX translate URL
$aiTnUrl = VikChannelManager::ajaxUrl(VCMFactory::getPlatform()->getUri()->addCSRF('index.php?option=com_vikchannelmanager&task=ai.translate'));
?>

<div
    class="vcm-app-tn-wrap"
    data-save-url="<?php echo JHtml::_('esc_attr', $saveUrl); ?>"
    data-ai-url="<?php echo JHtml::_('esc_attr', $aiTnUrl); ?>"
    data-language-id="<?php echo $this->languageRecord ? (int) $this->languageRecord->id : 0; ?>">

    <div class="vcm-app-tn-toolbar">
        <div class="vcm-app-tn-locale-wrap">
            <label class="vcm-app-tn-field">
                <span><?php echo JText::_('VCM_LOCALE_TAG'); ?></span>
                <input type="text" class="vcm-app-tn-locale" maxlength="35" placeholder="xx-XX"
                    value="<?php echo $this->languageRecord ? JHtml::_('esc_attr', $this->languageRecord->locale) : ''; ?>" <?php echo $this->languageRecord ? 'readonly' : ''; ?> />
            </label>
            <div class="vcm-app-tn-locale-hint" role="status" hidden></div>
        </div>

        <label class="vcm-app-tn-check">
            <input type="checkbox" class="vcm-app-tn-published" <?php echo $this->languageRecord && $this->languageRecord->published ? 'checked' : ''; ?> />
            <?php echo JText::_('VCMPAYMENTSTATUS1'); ?>
        </label>

        <input type="search" class="vcm-app-tn-search" placeholder="<?php echo JHtml::_('esc_attr', JText::_('VCM_APP_TN_SEARCH_PLCHLD')); ?>" />

        <select class="vcm-app-tn-filter">
            <option value="all"><?php echo JText::_('VCM_APP_TN_ALL_STRINGS'); ?></option>
            <option value="missing"><?php echo JText::_('VCM_APP_TN_MISSING'); ?></option>
            <option value="outdated"><?php echo JText::_('VCM_APP_TN_NEEDS_REVIEW'); ?></option>
            <option value="dirty"><?php echo JText::_('VCM_APP_TN_UNSAVED'); ?></option>
        </select>

        <span class="vcm-app-tn-stats" aria-live="polite"></span>

        <button type="button" class="btn btn-primary vcm-app-tn-save"><?php VikBookingIcons::e('save'); ?> <?php echo JText::_('SAVE'); ?></button>

        <div class="vcm-app-tn-actions">
            <button type="button" class="btn vcm-app-tn-ai-all">&#10024; <?php echo JText::_('VCM_TN_MISSING'); ?></button>
            <button type="button" class="btn vcm-app-tn-export"><?php VikBookingIcons::e('download'); ?> <?php echo JText::_('VCM_EXPORT_JSON'); ?></button>
            <button type="button" class="btn vcm-app-tn-export-en" title="<?php echo JHtml::_('esc_attr', JText::_('VCM_APP_ENG_SOURCE_HELP')); ?>"><?php VikBookingIcons::e('download'); ?> Download en.json</button>
        </div>
    </div>

    <div class="vcm-app-tn-list">
        <div class="vcm-app-tn-head">
            <div><?php echo JText::_('VCM_APP_TN_KEY'); ?></div>
            <div>English</div>
            <div><?php echo JText::_('VCM_APP_TN_TN'); ?></div>
        </div>

        <?php foreach ($this->languageStrings as $string) :
            $record = $map[(int) $string->id] ?? null;
            $value = $record ? $record->translation : '';
            $outdated = $record && $record->source_hash !== md5($string->definition);
            ?>
            <div class="vcm-app-tn-row<?php echo $outdated ? ' vcm-app-tn-row-outdated' : ''; ?>" data-id="<?php echo (int) $string->id; ?>">
                <div class="vcm-app-tn-key"><?php echo JHtml::_('esc_textarea', $string->string_key); ?></div>
                <div class="vcm-app-tn-source"><?php echo JHtml::_('esc_textarea', $string->definition); ?></div>
                <div class="vcm-app-tn-target">
                    <div class="vcm-app-tn-control">
                        <textarea class="vcm-app-tn-input" rows="<?php echo max(1, (int) ceil(strlen($string->definition) / 50)); ?>"
                            aria-label="<?php echo JHtml::_('esc_attr', $string->string_key); ?>"><?php echo JHtml::_('esc_textarea', $value); ?></textarea>
                        <button type="button" class="btn vcm-app-tn-ai" title="Translate with AI">&#10024;</button>
                    </div>
                    <?php if ($outdated) : ?>
                        <div class="vcm-app-tn-review">
                            <?php echo JText::_('VCM_APP_TN_ENG_CHANGED'); ?>
                            <button type="button" class="button-link vcm-app-tn-confirm"><?php echo JText::_('VCM_APP_TN_TN_CORRECT'); ?></button>
                        </div>
                    <?php endif; ?>
                    <div class="vcm-app-tn-error"></div>
                </div>
            </div>
        <?php endforeach; ?>

        <div class="vcm-app-tn-empty" hidden><?php echo JText::_('VCM_APP_TN_SEARCH_NORES'); ?></div>
    </div>
</div>

<style>
.vcm-app-tn-wrap { margin: 10px 20px 20px 0; }
.vcm-app-tn-toolbar { position: sticky; top: 32px; z-index: 10; display: flex; flex-wrap: wrap; align-items: center; gap: 12px; padding: 12px; background: #fff; border: 1px solid #c3c4c7; }
.vcm-app-tn-field { display: flex; align-items: center; gap: 6px; font-weight: 600; }
.vcm-app-tn-locale-wrap { max-width: 320px; }
.vcm-app-tn-locale-hint { margin-top: 4px; color: #8a6100; font-size: 12px; }
.vcm-app-tn-locale { width: 100px; }
.vcm-app-tn-search { flex: 1 1 220px; }
.vcm-app-tn-stats { color: #50575e; }
.vcm-app-tn-actions { display: flex; flex-wrap: wrap; gap: 8px; flex-basis: 100%; padding-top: 10px; border-top: 1px solid #f0f0f1; }
.vcm-app-tn-control { display: flex; align-items: flex-start; gap: 6px; }
.vcm-app-tn-error:empty { display: none; }
.vcm-app-tn-list { background: #fff; border: 1px solid #c3c4c7; border-top: 0; }
.vcm-app-tn-head, .vcm-app-tn-row { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.5fr) minmax(0, 1.5fr); gap: 12px; padding: 10px 12px; border-bottom: 1px solid #f0f0f1; }
.vcm-app-tn-head { font-weight: 600; background: #f6f7f7; }
.vcm-app-tn-row[hidden], .vcm-app-tn-empty[hidden] { display: none; }
.vcm-app-tn-row { border-left: 3px solid transparent; }
.vcm-app-tn-row-outdated { border-left-color: #dba617; }
.vcm-app-tn-row-dirty { border-left-color: #2271b1; background: #f0f6fc; }
.vcm-app-tn-row-invalid { border-left-color: #d63638; }
.vcm-app-tn-key { font-family: monospace; font-size: 12px; color: #646970; overflow-wrap: anywhere; }
.vcm-app-tn-source { white-space: pre-wrap; overflow-wrap: anywhere; }
.vcm-app-tn-input { width: 100%; resize: vertical; }
.vcm-app-tn-review { color: #8a6100; font-size: 12px; }
.vcm-app-tn-error { color: #d63638; font-size: 12px; }
.vcm-app-tn-empty { padding: 20px; text-align: center; }
@media (max-width: 782px) {
    .vcm-app-tn-toolbar { position: static; }
    .vcm-app-tn-head { display: none; }
    .vcm-app-tn-row { grid-template-columns: 1fr; gap: 4px; }
}
</style>

<script>
(function () {
    document.addEventListener('DOMContentLoaded', () => {
        const wrap = document.querySelector('.vcm-app-tn-wrap');
        const find = (name, root) => (root || wrap).querySelector('.vcm-app-tn-' + name);
        const localeInput = find('locale');
        const published = find('published');
        const search = find('search');
        const filter = find('filter');
        const saveButton = find('save');
        const nativeLocales = ['en', 'it', 'fr', 'es', 'de'];
        const batchSize = 100;
        let languageId = Number(wrap.dataset.languageId);
        let metaDirty = false;

        const rows = Array.from(wrap.querySelectorAll('.vcm-app-tn-row')).map((el) => {
            const input = find('input', el);
            return {
                el,
                input,
                id: el.dataset.id,
                saved: input.value,
                dirty: false,
                outdated: el.classList.contains('vcm-app-tn-row-outdated'),
                source: find('source', el).textContent,
                haystack: (find('key', el).textContent + '\n' + find('source', el).textContent).toLowerCase(),
            };
        });

        const placeholders = (text) => (text.match(/{{\s*[^{}]+?\s*}}/g) || [])
            .map((p) => p.replace(/\s/g, '')).sort().join();

        function validate(row) {
            const value = row.input.value.trim();
            const valid = !value || placeholders(value) === placeholders(row.source);
            row.el.classList.toggle('vcm-app-tn-row-invalid', !valid);
            find('error', row.el).textContent = valid ? '' : 'The {{placeholders}} must match the English text.';
            return valid;
        }

        function setDirty(row, dirty) {
            row.dirty = dirty;
            row.el.classList.toggle('vcm-app-tn-row-dirty', dirty);
        }

        function updateStats() {
            const done = rows.filter((r) => r.input.value.trim()).length;
            const review = rows.filter((r) => r.outdated).length;
            const percent = rows.length ? Math.floor(done / rows.length * 100) : 0;
            find('stats').textContent = `${done}/${rows.length} (${percent}%), ${review} to review`;
        }

        // applied only on search/filter changes, so a row never disappears while typing
        function applyFilters() {
            const term = search.value.trim().toLowerCase();
            let visible = 0;
            rows.forEach((row) => {
                const matches = !term || row.haystack.includes(term) || row.input.value.toLowerCase().includes(term);
                const status = filter.value === 'all'
                    || (filter.value === 'missing' && !row.input.value.trim())
                    || (filter.value === 'outdated' && row.outdated)
                    || (filter.value === 'dirty' && row.dirty);
                row.el.hidden = !(matches && status);
                visible += row.el.hidden ? 0 : 1;
            });
            find('empty').hidden = visible > 0;
        }

        function readLocale() {
            try {
                const locale = Intl.getCanonicalLocales(localeInput.value.trim().replace(/_/g, '-'))[0];
                return locale && !nativeLocales.includes(locale) ? locale : null;
            } catch (e) {
                return null;
            }
        }

        async function save() {
            const locale = readLocale();
            if (!locale) {
                // invalid locale
                toast(<?php echo json_encode(JText::_('VCM_INVALID_APP_TN_LOCALE')); ?>, VBOToast.ERROR_STATUS);
                localeInput.focus();
                return;
            }
            localeInput.value = locale;

            checkLocale();

            const dirty = rows.filter((r) => r.dirty);
            const pending = dirty.filter(validate);
            const invalid = dirty.length - pending.length;

            saveButton.disabled = true;

            try {
                // one request is sent even with no strings, to save the language itself
                let start = 0;
                do {
                    const batch = pending.slice(start, start + batchSize);
                    const sent = batch.map((r) => r.input.value);
                    const isPublished = published.checked;
                    const body = new FormData();
                    // a single field, so PHP max_input_vars is never an issue
                    body.append('data', JSON.stringify({
                        language_id: languageId,
                        locale,
                        published: isPublished ? 1 : 0,
                        translations: Object.fromEntries(batch.map((r, i) => [r.id, sent[i].trim()])),
                    }));

                    const response = await fetch(wrap.dataset.saveUrl, {
                        method: 'POST',
                        headers: {'X-CSRF-Token': '<?php echo addslashes(JSession::getFormToken()); ?>'},
                        body,
                        credentials: 'same-origin'
                    });
                    if (!response.ok) {
                        throw new Error('HTTP ' + response.status);
                    }
                    const result = await response.json();
                    if (!result.language_id) {
                        throw new Error('Unexpected response');
                    }

                    languageId = result.language_id;
                    localeInput.readOnly = true;
                    metaDirty = published.checked !== isPublished;

                    batch.forEach((row, i) => {
                        row.saved = sent[i];
                        setDirty(row, row.input.value !== row.saved);
                        row.outdated = false;
                        row.el.classList.remove('vcm-app-tn-row-outdated');
                        const review = find('review', row.el);
                        if (review) {
                            review.remove();
                        }
                    });

                    start += batchSize;
                } while (start < pending.length);

                // after saving
                toast(invalid ? `Saved, but ${invalid} string(s) with wrong placeholders were not.` : 'Saved.', invalid ? VBOToast.WARNING_STATUS : VBOToast.SUCCESS_STATUS);
            } catch (error) {
                toast('Save failed: ' + error.message, VBOToast.ERROR_STATUS);
            } finally {
                saveButton.disabled = false;
                updateStats();
            }
        }

        wrap.addEventListener('input', (event) => {
            const row = rows.find((r) => r.input === event.target);
            if (row) {
                setDirty(row, row.input.value !== row.saved);
                validate(row);
                updateStats();
            }
        });

        wrap.addEventListener('click', (event) => {
            if (event.target.classList.contains('vcm-app-tn-confirm')) {
                const row = rows.find((r) => r.el.contains(event.target));
                setDirty(row, true);
            }
        });

        search.addEventListener('input', applyFilters);
        filter.addEventListener('change', applyFilters);
        published.addEventListener('change', () => { metaDirty = true; });
        saveButton.addEventListener('click', save);

        window.addEventListener('beforeunload', (event) => {
            if (metaDirty || rows.some((r) => r.dirty)) {
                event.preventDefault();
                event.returnValue = '';
            }
        });

        const aiAllButton = find('ai-all');

        function toast(body, status) {
            VBOToast.enqueue(new VBOToastMessage({
                body,
                status,
                action: () => {
                    VBOToast.dispose(true);
                },
            }));
        }

        // non-blocking check: does the browser know this language?
        const localeHint = find('locale-hint');
        const nameResolver = (() => {
            try {
                return new Intl.DisplayNames(['en'], { type: 'language', fallback: 'none' });
            } catch (e) {
                return null; // not supported, no check
            }
        })();
        // country codes that are often typed instead of the language code
        const commonMistakes = { jp: 'ja', kr: 'ko', cn: 'zh', gr: 'el', se: 'sv', dk: 'da', cz: 'cs', ua: 'uk', il: 'he', vn: 'vi' };

        function checkLocale() {
            const raw = localeInput.value.trim();
            const mayBeInvalidMsg = <?php echo json_encode(JText::_('VCM_LOCALE_TAG_MAY_INVALID')); ?>;
            const didUMeanMsg = <?php echo json_encode(JText::_('VCM_DID_U_MEAN')); ?>;
            let message = '';

            if (raw && nameResolver) {
                let tag = null;
                let known = false;
                try {
                    tag = Intl.getCanonicalLocales(raw.replace(/_/g, '-'))[0];
                    known = !!nameResolver.of(tag);
                } catch (e) {
                    // not even a well-formed tag
                }

                if (!known) {
                    const base = (tag || raw).split(/[-_]/)[0].toLowerCase();
                    const suggestion = commonMistakes[base];
                    message = mayBeInvalidMsg.replace('%s', raw) + (suggestion ? ' ' + didUMeanMsg.replace('%s', suggestion) : '');
                }
            }

            localeHint.textContent = message;
            localeHint.hidden = !message;
        }

        localeInput.addEventListener('blur', checkLocale);

        // AI translation and export
        let bulkRunning = false;

        async function translateRow(row, locale, overwrite) {
            const button = find('ai', row.el);
            const before = row.input.value;
            button.disabled = true;

            try {
                const body = new FormData();
                body.append('locale', locale);
                body.append('text', row.source);

                const response = await fetch(wrap.dataset.aiUrl, {
                    method: 'POST',
                    headers: {'X-CSRF-Token': '<?php echo addslashes(JSession::getFormToken()); ?>'},
                    body,
                    credentials: 'same-origin'
                });
                if (!response.ok) {
                    throw new Error('HTTP ' + response.status);
                }
                const result = await response.json();
                if (typeof result.translated !== 'string' || !result.translated.trim()) {
                    throw new Error('Empty translation');
                }

                // never replace what was typed while waiting
                if (!overwrite && row.input.value !== before) {
                    return;
                }

                row.input.value = result.translated;
                setDirty(row, row.outdated || row.input.value !== row.saved);
                validate(row);
                updateStats();
            } finally {
                button.disabled = false;
            }
        }

        async function translateOne(row) {
            const locale = readLocale();
            if (!locale) {
                toast(<?php echo json_encode(JText::_('VCM_INVALID_APP_TN_LOCALE')); ?>, VBOToast.ERROR_STATUS);
                return;
            }

            try {
                await translateRow(row, locale, false);
            } catch (error) {
                toast('Translation failed: ' + error.message, VBOToast.ERROR_STATUS);
            }
        }

        async function translateAll() {
            if (bulkRunning) {
                // second click: stop after the current request
                bulkRunning = false;
                return;
            }

            const locale = readLocale();
            // only the rows left visible by the search and filter
            const missing = rows.filter((r) => !r.el.hidden && !r.input.value.trim());
            if (!locale) {
                toast(<?php echo json_encode(JText::_('VCM_INVALID_APP_TN_LOCALE')); ?>, VBOToast.ERROR_STATUS);
                return;
            }
            if (!missing.length) {
                toast('There are no missing translations among the visible strings.', VBOToast.NOTICE_STATUS);
                return;
            }

            if (!confirm(`Translate ${missing.length} string(s) with AI?`)) {
                return;
            }

            bulkRunning = true;
            let done = 0;
            let failed = 0;
            let streak = 0;

            // one request at a time
            for (const [i, row] of missing.entries()) {
                if (!bulkRunning || streak >= 3) {
                    break;
                }
                aiAllButton.textContent = `Stop (${i + 1}/${missing.length})`;
                if (row.input.value.trim()) {
                    continue;
                }
                try {
                    await translateRow(row, locale, false);
                    done++;
                    streak = 0;
                } catch (error) {
                    failed++;
                    streak++;
                }
            }

            bulkRunning = false;
            aiAllButton.textContent = '\u2728 ' + <?php echo json_encode(JText::_('VCM_TN_MISSING')); ?>;
            toast(`${done} translated, ${failed} failed. Review and save.`, failed ? VBOToast.WARNING_STATUS : VBOToast.SUCCESS_STATUS);
        }

        // rebuild the nested structure of en.json out of the dot keys
        function nest(entries, allKeys) {
            const root = Object.create(null);
            entries.forEach(([key, value]) => {
                const parts = key.split('.');
                // keep the key flat when one of its parents is a translation itself
                if (parts.some((part, i) => i && allKeys.has(parts.slice(0, i).join('.')))) {
                    root[key] = value;
                    return;
                }
                const leaf = parts.pop();
                let node = root;
                parts.forEach((part) => {
                    node = node[part] = node[part] || Object.create(null);
                });
                node[leaf] = value;
            });
            return root;
        }

        function downloadJson(data, filename) {
            const blob = new Blob([JSON.stringify(data, null, 4)], { type: 'application/json' });
            const link = document.createElement('a');
            link.href = URL.createObjectURL(blob);
            link.download = filename;
            document.body.appendChild(link);
            link.click();
            link.remove();
            setTimeout(() => URL.revokeObjectURL(link.href), 1000);
        }

        function exportJson() {
            const locale = readLocale();
            if (!locale) {
                toast(<?php echo json_encode(JText::_('VCM_INVALID_APP_TN_LOCALE')); ?>, VBOToast.ERROR_STATUS);
                return;
            }

            const entries = rows
                .map((r) => [find('key', r.el).textContent, r.input.value.trim()])
                .filter(([, value]) => value);
            const allKeys = new Set(rows.map((r) => find('key', r.el).textContent));

            downloadJson(nest(entries, allKeys), locale + '.json');
        }

        function exportEnglish() {
            const entries = rows.map((r) => [find('key', r.el).textContent, r.source]);
            const allKeys = new Set(entries.map(([key]) => key));
            downloadJson(nest(entries, allKeys), 'en.json');
        }

        find('export-en').addEventListener('click', exportEnglish);

        aiAllButton.addEventListener('click', translateAll);
        find('export').addEventListener('click', exportJson);
        wrap.addEventListener('click', (event) => {
            const button = event.target.closest('.vcm-app-tn-ai');
            if (button) {
                translateOne(rows.find((r) => r.el.contains(button)));
            }
        });

        checkLocale();

        updateStats();
    });
})();
</script>