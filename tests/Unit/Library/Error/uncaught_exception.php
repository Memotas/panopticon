<?php
/**
 * Registers Panopticon's real exception handler and throws an uncaught exception. Run in a child process by
 * UncaughtExceptionLoggingTest, with error_log pointing to a temporary file.
 */
define('AKEEBA', 1);

require dirname(__DIR__, 4) . '/defines.php';
require APATH_ROOT . '/vendor/autoload.php';

\Akeeba\Panopticon\Application\BootstrapUtilities::applyExceptionsHandler();

throw new RuntimeException('Uncaught for the log');
