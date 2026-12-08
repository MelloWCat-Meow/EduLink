<?php

namespace App\Support;

/**
 * The one check for every Mode QA aid: EDULINK_QA=true (config edulink.qa)
 * and not production. The environment is checked here as well, so a
 * production app stays closed even if the config was cached with QA on.
 */
final class ModeQa
{
    public static function aktif(): bool
    {
        return config('edulink.qa') === true && ! app()->environment('production');
    }
}
