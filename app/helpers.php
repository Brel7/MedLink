<?php

use App\Audit\AuditLogger;

if (! function_exists('audit')) {
    function audit(): AuditLogger
    {
        return app(AuditLogger::class);
    }
}
