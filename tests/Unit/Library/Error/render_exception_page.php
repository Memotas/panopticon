<?php
/**
 * Renders the debug exception page for a thrown exception cascade and prints it. Run in a separate PHP process by
 * ExceptionPageRenderTest, because the patched Symfony error handler classes must be loaded before the upstream ones.
 *
 * The secrets are assembled at runtime so that their literal values never show up in the page through the source
 * code excerpts of the stack trace.
 */
define('AKEEBA', 1);

require dirname(__DIR__, 4) . '/defines.php';
require APATH_ROOT . '/vendor/autoload.php';
require APATH_BASE . '/patches/symfony-error-handler/FlattenException.php';
require APATH_BASE . '/patches/symfony-error-handler/HtmlErrorRenderer.php';

$_POST   = ['pass' . 'word' => 'hunt' . 'er2-post'];
$_COOKIE = ['PHPSE' . 'SSID' => 'cookie' . 'secret999'];

$renderer = new Symfony\Component\ErrorHandler\ErrorRenderer\HtmlErrorRenderer(true);

try
{
	throw new RuntimeException('Boom </textarea><b>x</b>', 3, new LogicException('Inner cause'));
}
catch (Throwable $e)
{
	echo $renderer->render($e)->getAsString();
}
