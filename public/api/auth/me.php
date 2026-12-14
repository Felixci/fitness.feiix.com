<?php
declare(strict_types=1);

require __DIR__ . '/../lib/bootstrap.php';

require_method('GET');

$user = require_login();

json_out(['user' => $user]);
