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

$vik = new VikApplication(VersionListener::getID());

// build AJAX import JSON URL
$importUrl = VikChannelManager::ajaxUrl(VCMFactory::getPlatform()->getUri()->addCSRF('index.php?option=com_vikchannelmanager&task=apptranslations.importLanguage'));

?>

<div class="vcm-app-tn-import-wrapper">
    <button type="button" class="btn vcm-app-tn-import" data-url="<?php echo JHtml::_('esc_attr', $importUrl); ?>"><?php VikBookingIcons::e('upload'); ?> <?php echo JText::_('VCM_IMPORT_JSON'); ?></button>
    <input type="file" class="vcm-app-tn-import-file" accept=".json,application/json" hidden />
</div>

<?php
if (!$this->customLocales) {
    ?>
<p class="warn"><?php echo JText::_('VCM_NO_RESULTS'); ?></p>
    <?php
}
?>

<form action="index.php?option=com_vikchannelmanager" method="post" name="adminForm" id="adminForm" class="vcm-list-form">
    <div class="table-responsive">
        <table cellpadding="4" cellspacing="0" border="0" width="100%" class="<?php echo $vik->getAdminTableClass(); ?> vcm-list-table">
        <?php echo $vik->openTableHead(); ?>
            <tr>
                <th width="20">
                    <?php echo $vik->getAdminToggle(count($this->customLocales)); ?>
                </th>
                <th class="title" width="100"><?php echo JText::_('VCM_LOCALE_TAG'); ?></th>
                <th class="title center" width="200" align="center"><?php echo JText::_('VCMBCAHLANGUAGE'); ?></th>
                <th class="title center" width="100" align="center">%</th>
                <th class="title center" width="100" align="center"><?php echo JText::_('VCMMENUTACSTATUS'); ?></th>
                <th class="title center" width="150" align="center"><?php echo JText::_('VCM_CREATED_AT'); ?></th>
                <th class="title center" width="150" align="center"><?php echo JText::_('VCM_UPDATED_AT'); ?></th>
            </tr>
        <?php echo $vik->closeTableHead(); ?>
        <?php
        $k = 0;
        $i = 0;
        for ($i = 0, $n = count($this->customLocales); $i < $n; $i++) {
            $row = $this->customLocales[$i];
            ?>
            <tr class="row<?php echo $k; ?>">
                <td><input type="checkbox" id="cb<?php echo $i;?>" name="cid[]" value="<?php echo $row->id; ?>" onClick="<?php echo $vik->checkboxOnClick(); ?>"></td>
                <td>
                    <a href="index.php?option=com_vikchannelmanager&view=appmngtranslation&tn_id=<?php echo $row->id; ?>"><?php echo $row->locale; ?></a>
                </td>
                <td class="center vcm-app-tns-locale-tag" data-locale-tag="<?php echo JHtml::_('esc_attr', $row->locale); ?>">----</td>
                <td class="center"><?php echo sprintf('%d / %d (%d%%)', $row->_translatedStrings, $row->_totalStringsSource, $row->_completion); ?></td>
                <td class="center">
                    <a href="<?php echo VCMFactory::getPlatform()->getUri()->addCSRF('index.php?option=com_vikchannelmanager&task=apptranslations.toggleStatus&tn_id=' . $row->id); ?>">
                    <?php if ($row->published): ?>
                        <i class="<?php echo VikBookingIcons::i('check-circle', 'fa-2x'); ?>" style="color: green;"></i>
                    <?php else: ?>
                        <i class="<?php echo VikBookingIcons::i('times-circle', 'fa-2x'); ?>" style="color: #d9534f;"></i>
                    <?php endif; ?>
                    </a>
                </td>
                <td class="center"><?php echo JHtml::_('date', $row->created_at, 'd M Y H:i'); ?></td>
                <td class="center"><?php echo $row->updated_at && substr($row->updated_at, 0, 4) !== '0000' ? JHtml::_('date', $row->updated_at, 'd M Y H:i') : '---'; ?></td>
            </tr>
            <?php
            $k = 1 - $k;
        }
        ?>
        </table>
    </div>
    <input type="hidden" name="option" value="com_vikchannelmanager" />
    <input type="hidden" name="task" value="" />
    <input type="hidden" name="boxchecked" value="0" />
    <?php echo JHtml::_( 'form.token' ); ?>
</form>

<script>
(function () {
    document.addEventListener('DOMContentLoaded', () => {
        const button = document.querySelector('.vcm-app-tn-import');
        const input = document.querySelector('.vcm-app-tn-import-file');

        const toast = (body, status) => VBOToast.enqueue(new VBOToastMessage({
            body,
            status,
            action: () => {
                VBOToast.dispose(true);
            },
        }));

        document.querySelectorAll('.vcm-app-tns-locale-tag[data-locale-tag]').forEach((el) => {
            const mayBeInvalidMsg = <?php echo json_encode(JText::_('VCM_LOCALE_TAG_MAY_INVALID')); ?>;
            const siteLangId = <?php echo json_encode(substr(JFactory::getLanguage()->getTag() ?: 'en', 0, 2)); ?>;
            const localeId = el.dataset.localeTag;
            try {
                const resolver = new Intl.DisplayNames([siteLangId], { type: 'language', fallback: 'none' });
                let tag = Intl.getCanonicalLocales(localeId.replace(/_/g, '-'))[0];
                let langName = resolver.of(tag);
                if (langName) {
                    el.textContent = langName;
                }
            } catch (e) {
                // alert text
                el.textContent = mayBeInvalidMsg.replace('%s', localeId);
            }
        });

        async function upload(file, overwrite) {
            const body = new FormData();
            body.append('file', file);
            body.append('overwrite', overwrite ? 1 : 0);

            const response = await fetch(button.dataset.url, {
                method: 'POST',
                headers: {'X-CSRF-Token': '<?php echo addslashes(JSession::getFormToken()); ?>'},
                body,
                credentials: 'same-origin'
            });

            // the language exists already
            if (response.status === 409 && !overwrite) {
                if (confirm('This language exists already. Overwrite its translations and unpublish it?')) {
                    await upload(file, true);
                }
                return;
            }

            const text = await response.text();
            let result = {};
            try {
                result = JSON.parse(text);
            } catch (e) {
                // not JSON, keep the raw text
            }

            if (!response.ok || !result.url) {
                const detail = result.error || text.trim().slice(0, 200);
                throw new Error(detail ? `${detail} (HTTP ${response.status})` : 'HTTP ' + response.status);
            }

            if (result?.imported) {
                toast('Translations imported: ' + result.imported, VBOToast.SUCCESS_STATUS);
            }

            setTimeout(() => {
                // redirect to the view for managing the language translations just imported
                window.location.href = result.url;
            }, 1000);
        }

        button.addEventListener('click', () => input.click());

        input.addEventListener('change', async () => {
            const file = input.files[0];
            if (!file) {
                return;
            }
            button.disabled = true;
            try {
                await upload(file, false);
            } catch (error) {
                toast('Import failed: ' + error.message, VBOToast.ERROR_STATUS);
                setTimeout(() => {
                    document.location.reload();
                }, 2000);
            } finally {
                button.disabled = false;
                input.value = '';
            }
        });
    });
})();
</script>
