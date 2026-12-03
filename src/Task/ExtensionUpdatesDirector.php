<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

namespace Akeeba\Panopticon\Task;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Library\Enumerations\ExtensionSecurityLevel;
use Akeeba\Panopticon\Library\Task\AbstractCallback;
use Akeeba\Panopticon\Library\Task\Attribute\AsTask;
use Akeeba\Panopticon\Library\Task\Status;
use Akeeba\Panopticon\Library\Version\ExtensionAutoUpdateResolver;
use Akeeba\Panopticon\Model\Reports;
use Akeeba\Panopticon\Model\Site;
use Akeeba\Panopticon\Model\Sysconfig;
use Akeeba\Panopticon\Task\Trait\EnqueueExtensionUpdateTrait;
use Awf\Registry\Registry;
use Awf\Utils\ArrayHelper;

#[AsTask(
	name: 'extensionupdatesdirector',
	description: 'PANOPTICON_TASKTYPE_EXTENSIONUPDATESDIRECTOR'
)]
class ExtensionUpdatesDirector extends AbstractCallback
{
	use EnqueueExtensionUpdateTrait;

	public function __invoke(object $task, Registry $storage): int
	{
		$task->params ??= new Registry();
		$params       = ($task->params instanceof Registry) ? $task->params : new Registry($task->params);

		$limitStart = (int)$storage->get('limitStart', 0);
		$limit      = (int)$storage->get('limit', $params->get('limit', 100));
		$force      = (bool)$storage->get('force', $params->get('force', false));
		$filterIDs  = $storage->get('filter.ids', $params->get('ids', []));

		/**
		 * Reasoning behind this code:
		 *
		 * “The correct way to use LOCK TABLES and UNLOCK TABLES with transactional tables, such as InnoDB tables, is to
		 * begin a transaction with SET autocommit = 0 (not START TRANSACTION) followed by LOCK TABLES, and to not call
		 * UNLOCK TABLES until you commit the transaction explicitly.”
		 *
		 * This is meant to avoid deadlocks.
		 *
		 * @see https://dev.mysql.com/doc/refman/5.7/en/lock-tables.html
		 */
		// Lock the #__sites and #__tasks tables
		$db = $this->container->db;
		$db->setQuery('SET autocommit = 0')->execute();
		$sql = 'LOCK TABLES ' . $db->quoteName('#__sites') . ' WRITE, '
			. $db->quoteName('#__tasks') . ' WRITE, '
			. $db->quoteName('#__queue') . ' WRITE';
		$db->setQuery($sql)->execute();

		$siteIDs = $this->getSiteIDs($limitStart, $limit, $force, $filterIDs);

		if (empty($siteIDs))
		{
			$this->logger->info('No more sites in need of automatic extension updates.');

			$db->unlockTables();
			$db->setQuery('SET autocommit = 1')->execute();

			return Status::OK->value;
		}

		$this->logger->info(sprintf(
			'Found a further %d site(s) to process for automatic extension updates.',
			count($siteIDs)
		));

		// Set `extensions.lastAutoUpdateEnqueueTime` to current timestamp for all sites to be processed
		$query = $db->getQuery(true)
					->update($db->quoteName('#__sites'));
		$query->set(
			$db->quoteName('config') . '= JSON_SET(' . $db->quoteName('config') . ',' .
			$db->quote('$.extensions.lastAutoUpdateEnqueueTime') . ',' . $db->quote(time()) . ')'
		)
			  ->where($db->quoteName('id') . ' IN(' . implode(',', $siteIDs) . ')');
		$db->setQuery($query)->execute();

		// End the transaction
		$db->setQuery('COMMIT')->execute();
		$db->unlockTables();
		$db->setQuery('SET autocommit = 1')->execute();

		/** @var Site $site */
		$site = $this->container->mvcFactory->makeTempModel('Site');

		/** @var Sysconfig $sysConfigModel */
		$sysConfigModel             = $this->container->mvcFactory->makeTempModel('Sysconfig');
		$globalExtUpdatePreferences = $sysConfigModel->getExtensionPreferencesAndMeta(null);
		$defaultExtUpdatePreference = $this->container->appConfig->get('tasks_extupdate_install', 'none');

		foreach ($siteIDs as $id)
		{
			$site->reset();

			try
			{
				$site->findOrFail($id);
			}
			catch (\RuntimeException $e)
			{
				$this->logger->notice(
					sprintf('Site %d not found; skipping.', $id)
				);

				continue;
			}

			$siteConfig = $site->getConfig() ?? new Registry();
			$extensions = (array)$siteConfig->get('extensions.list');

			if (empty($extensions))
			{
				$this->logger->debug(
					sprintf(
						'There are no known extensions for site #%d (%s)',
						$site->id, $site->name
					)
				);

				continue;
			}

			$extensionsWithMeta = $sysConfigModel->getExtensionPreferencesAndMeta($site->id);

			$lastSeenVersions = $siteConfig->get('director.extensionupdates.lastSeen', []) ?: [];
			$lastSeenVersions = is_object($lastSeenVersions) ? (array)$lastSeenVersions : $lastSeenVersions;
			$lastSeenVersions = is_array($lastSeenVersions) ? $lastSeenVersions : [];

			$extensions = array_filter(
				$extensions,
				function ($item) use (
					$globalExtUpdatePreferences, $defaultExtUpdatePreference, $sysConfigModel, $extensionsWithMeta,
					$lastSeenVersions
				): bool
				{
					// Can't update an extension without any update sites to its name, right?
					if (!$item->hasUpdateSites)
					{
						return false;
					}

					// Can't update if we need a Download Key which has not been provided or is invalid
					if (($item->downloadkey?->supported ?? false) && !($item->downloadkey?->valid ?? false))
					{
						return false;
					}

					/**
					 * Can't update an extension without version information, or when the installed version is newer
					 * than the ostensibly latest version.
					 */
					$currentVersion = $item->version?->current;
					$newVersion     = $item->version?->new;

					if (empty($currentVersion) || empty($newVersion) || $currentVersion === $newVersion
						|| version_compare($currentVersion, $newVersion, 'ge'))
					{
						return false;
					}

					// Skip extension if its new version is the same we last saw trying to update it.
					$lastSeenVersion = $lastSeenVersions[$item->extension_id] ?? null;

					if ($lastSeenVersion !== null && $lastSeenVersion == $newVersion)
					{
						return false;
					}

					// Get the extension shortname (key)
					$key = $sysConfigModel
						->getExtensionShortname($item->type, $item->element, $item->folder, $item->client_id);

					// Parse the update preference
					$effectivePreference =
						$extensionsWithMeta[$key]?->preference ?: $globalExtUpdatePreferences[$key]?->preference;
					$effectivePreference = $effectivePreference ?: $defaultExtUpdatePreference;

					$securityPreference = $sysConfigModel->getEffectiveExtensionSecurityPreference(
						(string) $key, $extensionsWithMeta, $globalExtUpdatePreferences
					);

					// Exclude extensions we are told to do nothing with.
					return ExtensionAutoUpdateResolver::decide(
							(string) $effectivePreference, (string) $currentVersion, (string) $newVersion,
							ExtensionSecurityLevel::fromExtension($item)?->value, $securityPreference
						) !== 'none';
				}
			);

			if (empty($extensions))
			{
				$this->logger->debug(
					sprintf(
						'There are no extensions which need to be updated on site #%d (%s)',
						$site->id, $site->name
					)
				);

				continue;
			}

			// Enqueue necessary updates
			$numExtensionsUpdate = 0;
			$numExtensionsEmail = 0;

			foreach ($extensions as $item)
			{
				$key = $sysConfigModel
					->getExtensionShortname($item->type, $item->element, $item->folder, $item->client_id);

				if (empty($key))
				{
					// Invalid extension
					continue;
				}

				// Log extension update found
				try {
					Reports::fromExtensionUpdateFound(
						$site->getId(),
						$key,
						$item->name,
						$item->version?->current,
						$item->version?->new,
						ExtensionSecurityLevel::fromExtension($item)?->value
					)->save();
				} catch (\Throwable $e) {
					$this->logger->error(
						sprintf(
							'Problem saving report log entry [%s:%s]: %d %s',
							$e->getFile(), $e->getLine(), $e->getCode(), $e->getMessage()
						)
					);
				}

				$effectivePreference =
					$extensionsWithMeta[$key]?->preference ?: $globalExtUpdatePreferences[$key]?->preference;
				$effectivePreference = $effectivePreference ?: $defaultExtUpdatePreference;

				$securityLevel      = ExtensionSecurityLevel::fromExtension($item)?->value;
				$securityPreference = $sysConfigModel->getEffectiveExtensionSecurityPreference(
					$key, $extensionsWithMeta, $globalExtUpdatePreferences
				);

				/**
				 * The single source of truth for the decision is the resolver. It returns:
				 *
				 * - `none`. Do nothing (defensive; the filter above already drops these).
				 * - `email`. Only send an email.
				 * - `update`. Install the update.
				 */
				$decision = ExtensionAutoUpdateResolver::decide(
					(string) $effectivePreference, (string) $item->version?->current, (string) $item->version?->new,
					$securityLevel, $securityPreference
				);

				if ($decision === 'none')
				{
					continue;
				}

				if ($decision === 'update' && $securityLevel !== null
				    && ExtensionAutoUpdateResolver::decide(
					    (string) $effectivePreference, (string) $item->version?->current,
					    (string) $item->version?->new
				    ) !== 'update')
				{
					$this->logger->debug(
						sprintf(
							'Security override: installing %s (level %s, threshold %s)',
							$key,
							ExtensionSecurityLevel::from($securityLevel)->name,
							$securityPreference
						)
					);
				}

				// EnqueueExtensionUpdateTrait only distinguishes `email` from anything else, which means `update`.
				$enqueueMode = $decision === 'email' ? 'email' : 'major';

				$added = $this->enqueueExtensionUpdate($site, $item->extension_id, $enqueueMode);

				if ($added)
				{
					$enqueueMode === 'email' ? $numExtensionsEmail++ : $numExtensionsUpdate++;
				}
			}

			/**
			 * If I am here there is at least one extension which needs automatic updates. Therefore, I need to make
			 * sure that there is an extensions update task scheduled for this site.
			 */
			$this->scheduleExtensionsUpdateForSite($site, $this->container);

			/**
			 * ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
			 * LOGGING ONLY BELOW THIS LINE
			 * ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
			 */
			if ($numExtensionsUpdate > 0)
			{
				if ($numExtensionsUpdate === 1)
				{
					$this->logger->debug(
						sprintf(
							'1 extension was queued for automatic updates on site #%d (%s)',
							$site->id, $site->name
						)
					);
				}
				else
				{
					$this->logger->debug(
						sprintf(
							'%d extensions were queued for automatic updates on site #%d (%s)',
							$numExtensionsUpdate, $site->id, $site->name
						)
					);
				}

				continue;
			}

			if ($numExtensionsEmail > 0)
			{
				if ($numExtensionsEmail === 1)
				{
					$this->logger->debug(
						sprintf(
							'1 extension was queued for update email on site #%d (%s)',
							$site->id, $site->name
						)
					);
				}
				else
				{
					$this->logger->debug(
						sprintf(
							'%d extensions were queued for update emails on site #%d (%s)',
							$numExtensionsUpdate, $site->id, $site->name
						)
					);
				}

				continue;
			}

			if ($numExtensionsUpdate <= 0 && $numExtensionsEmail <= 0)
			{
				$this->logger->debug(
					sprintf(
						'No extension were queued for automatic updates or email on site #%d (%s) - all extensions were already queued up',
						$site->id, $site->name
					)
				);
			}
		}

		$storage->set('limitStart', $limitStart + $limit);

		return Status::WILL_RESUME->value;
	}

	private function getSiteIDs(int $limitStart = 0, int $limit = 100, bool $force = false, array $ids = []): array
	{
		$db    = $this->container->db;
		$query = $db->getQuery(true)
					->select($db->quoteName('id'))
					->from($db->quoteName('#__sites'));
		$query->where([
			$db->quoteName('enabled') . ' = 1',
		]);

		// Only fetch Joomla! sites. NB! Legacy records do not have a cmsType.
		$query->andWhere([
			$query->jsonExtract($db->quoteName('config'), '$.cmsType') . ' = ' . $db->quote('joomla'),
			$query->jsonExtract($db->quoteName('config'), '$.cmsType') . ' IS NULL'
		]);

		if (!$force)
		{
			// Only allow update enqueueing to run every 30'
			$timeLimit = time() - 1800;

			$query->extendWhere('AND', [
				$query->jsonExtract($db->quoteName('config'), '$.extensions.lastAutoUpdateEnqueueTime') . ' IS NULL',
				$query->jsonExtract($db->quoteName('config'), '$.extensions.lastAutoUpdateEnqueueTime') . ' <= ' .
				$db->quote($timeLimit),
			], 'OR');
		}

		$ids = ArrayHelper::toInteger($ids);
		$ids = array_filter($ids, fn($x) => !empty($x));

		if (!empty($ids))
		{
			$query->where(
				$db->quoteName('id') . ' IN (' . implode(',', $ids) . ')'
			);
		}

		return $db->setQuery($query, $limitStart, $limit)->loadColumn() ?: [];
	}
}