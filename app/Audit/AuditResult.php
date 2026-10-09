<?php

namespace App\Audit;

enum AuditResult: string
{
    case Success = 'success';
    case Denied = 'denied';
    case Failed = 'failed';
}
