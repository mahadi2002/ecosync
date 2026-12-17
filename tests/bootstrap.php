<?php
declare(strict_types=1);

// PHPUnit bootstrap: Composer autoload (App\ and Tests\) and the app's time zone.
require dirname(__DIR__) . '/vendor/autoload.php';

date_default_timezone_set('Asia/Dhaka');
