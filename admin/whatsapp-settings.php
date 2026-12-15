<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
admin_only();

header('Location: index.php', true, 302);
exit;
