<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

defined('AKEEBA') || die;

/**
 * Error alert for when the remote site could not be reached or answered with an HTTP error.
 *
 * @var \Akeeba\Panopticon\View\Overrides\Html $this
 */
?>
<div class="alert alert-danger" id="pnp-overrides-unreachable">
    <h4 class="alert-heading">
        @if($this->siteHttpStatus !== null)
            {{{ sprintf($this->getLanguage()->text('PANOPTICON_SITES_ERR_HTTP_ERROR'), $this->siteHttpStatus) }}}
        @else
            @lang('PANOPTICON_SITES_ERR_CONNECTION_ERROR')
        @endif
    </h4>
    <p class="mb-0">
        @lang('PANOPTICON_SITES_LBL_REFRESH_AND_RETRY')
    </p>
</div>
