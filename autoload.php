<?php
function autoloadModel($className)
{
    $filename = __DIR__ . '/Model/' . $className . '.class.php';

    if (is_readable($filename)) {
        require $filename;
    }
}

function autoloadController($className)
{
    $filename = __DIR__ . '/Controller/' . $className . '.class.php';
    if (is_readable($filename)) {
        require $filename;
    }
}
spl_autoload_register('autoloadModel');
spl_autoload_register('autoloadController');
