<?php

declare(strict_types=1);

abstract class Krone_Invoice_Cronjob_Base extends VBOCronJob
{
    use VBOCronTrackerUnused;

    protected function assertLocalCronEnvironment(): void
    {
        Krone_Accounting_Profile::check('cron');
        if (!function_exists('wp_get_environment_type') || wp_get_environment_type() !== 'local'
            || !defined('KRONE_ACCOUNTING_ISOLATED_TEST') || KRONE_ACCOUNTING_ISOLATED_TEST !== true
            || !defined('DISABLE_WP_CRON') || DISABLE_WP_CRON !== true) {
            throw new DomainException('Krone-Cronjobs sind nur lokal mit Isolationsschutz und deaktiviertem WP-Cron zulässig.');
        }
    }

    protected function cronParameter(string $name, $default = null)
    {
        return $this->params->get($name, $default);
    }

    protected function cronId(): int
    {
        $data = $this->getData();
        return is_object($data) ? (int) ($data->id ?? 0) : 0;
    }
}
