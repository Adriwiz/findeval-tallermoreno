<?php
declare(strict_types=1);

define('DB_HOST', getenv('DB_HOST') ?: 'db');
define('DB_USER', getenv('DB_USER') ?: '');
define('DB_PASS', getenv('DB_PASS') ?: '');
define('DB_NAME', getenv('DB_NAME') ?: '');
define('APP_SECRET', getenv('APP_SECRET') ?: '');
define('UPLOAD_DIR', getenv('UPLOAD_DIR') ?: '/var/lib/tallermoreno/uploads');
define('BUDGET_DIR', getenv('BUDGET_DIR') ?: '/var/lib/tallermoreno/budgets');
