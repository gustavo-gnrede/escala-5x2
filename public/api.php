<?php
declare(strict_types=1);
require (getenv('ESCALA_APP') ?: dirname(__DIR__) . '/app') . '/lib/api.php';
rodar_api();
