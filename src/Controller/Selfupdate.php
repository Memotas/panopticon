<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

namespace Akeeba\Panopticon\Controller;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Controller\Trait\ACLTrait;
use Akeeba\Panopticon\Library\Task\TasksPausedTrait;
use Awf\Mvc\Controller;

class Selfupdate extends Controller
{
	use ACLTrait;
	use TasksPausedTrait;

	public function execute($task)
	{
		$this->aclCheck($task);

		return parent::execute($task);
	}

	public function onBeforeDefault(): bool
	{
		/**
		 * Do NOT clear the paused flag here. Every failed update step redirects to this page, so clearing it would
		 * resume the scheduled tasks right after a failed update. They stay paused until an update completes, the
		 * dashboard is opened, or a Super User uses the Resume tasks button.
		 */
		$force = $this->input->getInt('force', false);

		if ($force)
		{
			/** @var \Akeeba\Panopticon\Model\Selfupdate $model */
			$model = $this->getModel();
			$model->bustCache();
			$model->getUpdateInformation(true);

			$this->setRedirect($this->getContainer()->router->route('index.php?view=selfupdate'));

			$this->redirect();
		}

		$this->getView()->force       = $force;
		$this->getView()->tasksPaused = $this->getTasksPausedFlag();

		return true;
	}

	/**
	 * Resume the scheduled tasks although the update did not complete.
	 *
	 * POST-only and CSRF-protected: it changes state. Only Super Users get here (see $aclChecks).
	 */
	public function resumetasks()
	{
		$this->csrfProtection();

		$url = $this->container->router->route('index.php?view=selfupdate');

		if (strtoupper($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST')
		{
			$this->setRedirect($url, $this->getLanguage()->text('PANOPTICON_SELFUPDATE_ERR_POST_ONLY'), 'error');

			return;
		}

		$this->setTasksPausedFlag(false);

		$user = $this->container->userManager->getUser();

		$this->container->loggerFactory->get('selfupdate')->warning(
			'Scheduled tasks were resumed manually although the self-update did not complete',
			['user_id' => (int) $user->getId(), 'username' => $user->getUsername()]
		);

		$this->setRedirect($url, $this->getLanguage()->text('PANOPTICON_SELFUPDATE_LBL_TASKS_RESUMED'), 'warning');
	}

	/**
	 * Builds the message for a failed step. When the tasks are paused, it says that they stay paused.
	 */
	private function failureMessage(string $languageKey, \Throwable $e): string
	{
		$message = $this->getLanguage()->text($languageKey) . ' ' . $e->getMessage();

		if ($this->getTasksPausedFlag())
		{
			$message .= ' ' . $this->getLanguage()->text('PANOPTICON_SELFUPDATE_ERR_TASKS_STAY_PAUSED');
		}

		return $message;
	}

	public function preupdate()
	{
		$this->csrfProtection();

		if (defined('APATH_IN_DOCKER') && APATH_IN_DOCKER)
		{
			$this->setRedirect(
				$this->container->router->route('index.php?view=selfupdate'),
				$this->getLanguage()->text('PANOPTICON_SELFUPDATE_ERR_UNDERDOCKER'),
				'error'
			);

			return;
		}

		if (!$this->getTasksPausedFlag())
		{
			$this->setTasksPausedFlag(true);
		}

		if (!$this->areTasksRunning())
		{
			$token = $this->container->session->getCsrfToken()->getValue();
			$url   = $this->container->router->route('index.php?view=selfupdate&task=update')
			         . '&' . urlencode($token) . '=1';

			$this->setRedirect($url);
		}

		$this->getView()->setLayout('preupdate');
		$this->display();
	}

	public function update()
	{
		$this->csrfProtection();

		if (defined('APATH_IN_DOCKER') && APATH_IN_DOCKER)
		{
			$this->setRedirect(
				$this->container->router->route('index.php?view=selfupdate'),
				$this->getLanguage()->text('PANOPTICON_SELFUPDATE_ERR_UNDERDOCKER'),
				'error'
			);

			return;
		}

		/** @var \Akeeba\Panopticon\Model\Selfupdate $model */
		$model = $this->getModel();

		try
		{
			$targetFile = $model->download();
		}
		catch (\Exception $e)
		{
			$url = $this->container->router->route('index.php?view=selfupdate');

			$this->setRedirect(
				$url,
				$this->failureMessage('PANOPTICON_SELFUPDATE_ERR_DOWNLOADFAILED', $e),
				'error'
			);

			// Stop at the failed step; do not redirect on to the next one.
			return;
		}

		$this->container->segment->setFlash('selfupdate.localfile', $targetFile);

		$token = $this->container->session->getCsrfToken()->getValue();
		$url   = $this->container->router->route('index.php?view=selfupdate&task=install')
		         . '&' . urlencode($token) . '=1';

		$this->setRedirect($url);
	}

	public function install()
	{
		$this->csrfProtection();

		if (defined('APATH_IN_DOCKER') && APATH_IN_DOCKER)
		{
			$this->setRedirect(
				$this->container->router->route('index.php?view=selfupdate'),
				$this->getLanguage()->text('PANOPTICON_SELFUPDATE_ERR_UNDERDOCKER'),
				'error'
			);

			return;
		}

		/** @var \Akeeba\Panopticon\Model\Selfupdate $model */
		$model = $this->getModel();

		try
		{
			$sourceFile = $this->container->segment->getFlash('selfupdate.localfile');

			if (empty($sourceFile))
			{
				/**
				 * The download step did not hand over a package. Use a staged update.zip only if it matches the
				 * checksum of the release; otherwise it may be a leftover or incomplete file, so download again.
				 * The download step always sets the flash, so this cannot loop.
				 */
				$sourceFile = $model->resolveUpdatePackagePath();

				if ($sourceFile === null || !$model->packageMatchesLatest($sourceFile))
				{
					$token = $this->container->session->getCsrfToken()->getValue();

					$this->setRedirect(
						$this->container->router->route('index.php?view=selfupdate&task=update')
						. '&' . urlencode($token) . '=1'
					);

					return;
				}
			}

			$model->performInstall($sourceFile);
		}
		catch (\Exception $e)
		{
			$url = $this->container->router->route('index.php?view=selfupdate');

			$this->setRedirect(
				$url,
				$this->failureMessage('PANOPTICON_SELFUPDATE_ERR_EXTRACTFAILED', $e),
				'error'
			);

			// Stop at the failed step; do not redirect on to the next one.
			return;
		}

		$token = $this->container->session->getCsrfToken()->getValue();
		$url   = $this->container->router->route('index.php?view=selfupdate&task=postinstall')
		         . '&' . urlencode($token) . '=1';

		$this->setRedirect($url);
	}

	public function postinstall()
	{
		/**
		 * The new code's first request may not see the token the old code put in the URL. The files are already
		 * replaced at this point, so failing hard would leave the update unfinished. Instead, ask the user to
		 * confirm; the button POSTs a fresh token, which csrfProtection() checks below on the next request.
		 *
		 * This page changes no state. Only this task is relaxed; all others fail on an invalid token.
		 */
		try
		{
			$this->csrfProtection();
		}
		catch (\Exception)
		{
			$this->getView()->setLayout('postinstall_confirm');
			$this->display();

			return;
		}

		/** @var \Akeeba\Panopticon\Model\Selfupdate $model */
		$model = $this->getModel();

		try
		{
			$model->postUpdate();

			$this->setTasksPausedFlag(false);
		}
		catch (\Exception $e)
		{
			$url = $this->container->router->route('index.php?view=selfupdate');

			$this->setRedirect(
				$url,
				$this->failureMessage('PANOPTICON_SELFUPDATE_ERR_POSTINSTALLFAILED', $e),
				'error'
			);

			// Stop at the failed step; do not redirect on to the next one.
			return;
		}

		$url = $this->container->router->route('index.php?view=selfupdate');

		$this->setRedirect($url, $this->getLanguage()->text('PANOPTICON_SELFUPDATE_LBL_SUCCESS'), 'success');
	}
}