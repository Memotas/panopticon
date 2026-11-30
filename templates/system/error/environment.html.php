<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

defined('AKEEBA') || die;

function errorHandlerPrettyPrintArray (array $arr): void {
	if (empty($arr))
	{
		echo "<strong>(No data)</strong>";
	}

	?>
	<table class="table table-striped">
		<?php foreach ($arr as $k => $v): ?>
			<tr>
				<th scope="row" width="25%">
					<?= htmlentities($k, ENT_COMPAT) ?>
				</th>
				<td>
					<?php
					if (is_bool($v))
					{
						echo $v ? 'true' : 'false';
					}
					elseif (is_string($v) || is_numeric($v))
					{
						echo htmlentities($v, ENT_COMPAT);
					}
					else
					{
						try {
							$toArray = (array) $v;

							errorHandlerPrettyPrintArray($toArray);
						} catch (Throwable $e) {
							echo "<code>" . htmlentities(print_r($v, ENT_COMPAT)) . "</code>";
						}
					}
					?>
				</td>
			</tr>
		<?php endforeach; ?>
	</table>
	<?php
}
?>
<h3>System information</h3>
<table class="table table-striped">
	<tr>
		<td>Operating System (reported by PHP)</td>
		<td><?= PHP_OS ?></td>
	</tr>
	<tr>
		<td>PHP version (as reported <em>by your server</em>)</td>
		<td><?= PHP_VERSION ?></td>
	</tr>
	<tr>
		<td>PHP Built On</td>
		<td><?= htmlentities(php_uname()) ?></td>
	</tr>
	<tr>
		<td>PHP SAPI</td>
		<td><?= PHP_SAPI ?></td>
	</tr>
	<tr>
		<td>Server identity</td>
		<td><?= htmlentities(isset($_SERVER['SERVER_SOFTWARE']) ? $_SERVER['SERVER_SOFTWARE'] : getenv('SERVER_SOFTWARE')) ?></td>
	</tr>
	<tr>
		<td>Browser identity</td>
		<td><?= htmlentities(isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '') ?></td>
	</tr>
	<tr>
		<td>Panopticon version and date</td>
		<td>
			<?= defined('AKEEBA_PANOPTICON_VERSION') ? AKEEBA_PANOPTICON_VERSION : 'Unknown' ?>
			&bull;
			<?= defined('AKEEBA_PANOPTICON_DATE') ? AKEEBA_PANOPTICON_DATE : 'Unknown' ?>
		</td>
	</tr>
	<?php
	try
	{
		$db = \Akeeba\Panopticon\Factory::getContainer()?->db;
	}
	catch (Throwable $e)
	{
		$db = null;
	}
	if (!is_null($db)):
		?>
		<tr>
			<td>Database driver name</td>
			<td><?= $db->name ?></td>
		</tr>
		<tr>
			<td>Database server version</td>
			<td><?= $db->getVersion() ?></td>
		</tr>
		<tr>
			<td>Database collation</td>
			<td><?= $db->getCollation() ?></td>
		</tr>
	<?php endif; ?>
	<tr>
		<td>PHP Memory limit</td>
		<td><?= function_exists('ini_get') ? htmlentities(ini_get('memory_limit')) : 'N/A' ?></td>
	</tr>
	<tr>
		<td>Peak Memory usage</td>
		<td><?= function_exists('memory_get_peak_usage') ? sprintf('%0.2fM', (memory_get_peak_usage() / 1024 / 1024)) : 'N/A' ?></td>
	</tr>
	<tr>
		<td>PHP Timeout (seconds)</td>
		<td><?= function_exists('ini_get') ? htmlentities(ini_get('max_execution_time')) : 'N/A' ?></td>
	</tr>
</table>

<?php
/**
 * The request, session and PHP data below comes from ErrorReport::collectEnvironment(), the same redacted data which
 * goes into the JSON tab. Cookie values, session and CSRF tokens, passwords etc. are shown as "[redacted]".
 *
 * @var array $environment
 */
$environment = $environment ?? [];
$request     = $environment['request'] ?? [];
?>
<p><em>Cookie values, tokens, passwords and other secrets are redacted.</em></p>
<h3>Request information</h3>
<h4>$_GET</h4>
<?php errorHandlerPrettyPrintArray($request['get'] ?? []) ?>
<h4>$_POST</h4>
<?php errorHandlerPrettyPrintArray($request['post'] ?? []) ?>
<h4>$_COOKIE</h4>
<?php errorHandlerPrettyPrintArray($request['cookie'] ?? []) ?>
<h4>$_REQUEST</h4>
<?php errorHandlerPrettyPrintArray($request['request'] ?? []) ?>

<h3>Session state</h3>
<?php
if (!empty($environment['session']))
{
	errorHandlerPrettyPrintArray($environment['session']);
}
else
{
	echo "(not accessible)";
}
?>

<h3>PHP Settings</h3>
<?php errorHandlerPrettyPrintArray($environment['php'] ?? []) ?>


<h3>Loaded PHP Extensions</h3>
<table class="table table-striped">
	<?php foreach ($environment['extensions'] ?? [] as $section => $data): ?>
		<tr>
			<th scope="row" width="25%"><?= htmlentities($section) ?></th>
			<td>
				<?php errorHandlerPrettyPrintArray($data) ?>
			</td>
		</tr>
	<?php endforeach; ?>
</table>
