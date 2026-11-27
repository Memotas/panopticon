<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

namespace Akeeba\Panopticon\View\Overrides;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Model\Overrides;
use Akeeba\Panopticon\Model\Site;
use Akeeba\Panopticon\View\Trait\CrudTasksTrait;
use Awf\Mvc\DataView\Html as BaseHtmlView;
use Awf\Pagination\Pagination;
use Awf\Utils\Collection;
use Awf\Utils\Template;
use GuzzleHttp\Exception\BadResponseException;
use GuzzleHttp\Exception\TransferException;

class Html extends BaseHtmlView
{
	use CrudTasksTrait;

	public Site $site;

	/**
	 * Set when the remote site could not be reached, or answered with an HTTP error, while loading the data.
	 *
	 * @var   bool
	 * @since 2.5.0
	 */
	public bool $siteUnreachable = false;

	/**
	 * The HTTP status code of the remote site's error response, when it answered with one.
	 *
	 * Null when the site did not answer at all (see $siteUnreachable).
	 *
	 * @var   int|null
	 * @since 2.5.0
	 */
	public ?int $siteHttpStatus = null;

	public function onBeforeBrowse()
	{
		$this->addButton(
			'back',
			[
				'url' => $this->container->router->route(
					sprintf(
						'index.php?view=site&task=read&id=%d',
						$this->site->id
					)
				)
			]
		);
		$this->setTitle($this->getLanguage()->text('PANOPTICON_OVERRIDES_TITLE'));

		$this->getModel()->setSite($this->site);

		try
		{
			if (!parent::onBeforeBrowse())
			{
				return false;
			}
		}
		catch (TransferException $e)
		{
			// The site is down, unreachable, or answered with an HTTP error (4xx, 5xx). Render the page with an error
			// alert instead of an HTTP 500.
			$this->siteUnreachable = true;
			$this->siteHttpStatus  = $e instanceof BadResponseException ? $e->getResponse()->getStatusCode() : null;
			$this->items           = new Collection();
			$this->itemsCount      = 0;
		}

		$this->lists->limitStart = $this->getModel()->getState('limitstart', 0);
		$this->lists->limit = $this->getModel()->getState('limit', 20);

		// Pagination
		$displayedLinks = 10;
		$this->pagination = new Pagination($this->itemsCount, $this->lists->limitStart, $this->lists->limit, $displayedLinks, $this->container);

		return true;
	}

	protected function onBeforeRead()
	{
		$this->addButton(
			'back',
			[
				'url' => $this->container->router->route(
					sprintf(
						'index.php?view=overrides&site_id=%d',
						$this->site->id
					)
				)
			]
		);
		$this->setTitle($this->getLanguage()->text('PANOPTICON_OVERRIDES_TITLE_READ'));

		/** @var Overrides $model */
		$model = $this->getModel();
		$model->setSite($this->site);

		try
		{
			$this->item = $model->getItem();
		}
		catch (TransferException $e)
		{
			// The site is down, unreachable, or answered with an HTTP error (4xx, 5xx). Show an error alert instead
			// of claiming that the override does not exist.
			$this->siteUnreachable = true;
			$this->siteHttpStatus  = $e instanceof BadResponseException ? $e->getResponse()->getStatusCode() : null;
			$this->item            = null;
		}

		if (!parent::onBeforeRead())
		{
			return false;
		}

		$document = $this->container->application->getDocument();
		$document->addScriptOptions(
			'panopticon.rememberTab', [
				'key' => 'panopticon.overrideRead.rememberTab',
			]
		);
		Template::addJs('media://js/remember-tab.js', $this->getContainer()->application);

		return true;
	}


}