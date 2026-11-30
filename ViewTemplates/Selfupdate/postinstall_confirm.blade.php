<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

defined('AKEEBA') || die;

/** @var \Akeeba\Panopticon\View\Selfupdate\Html $this */

?>

<div class="mt-3 mb-4 mx-2 py-4 px-2 bg-info border-info rounded-3 text-center text-white">
    <div class="display-1">
        <span class="fa fa-flag-checkered" aria-hidden="true"></span>
    </div>
    <h3 class="display-4">
        @lang('PANOPTICON_SELFUPDATE_LBL_POSTINSTALL_CONFIRM_HEAD')
    </h3>
</div>

<p class="mx-2 text-center">
    @lang('PANOPTICON_SELFUPDATE_LBL_POSTINSTALL_CONFIRM_BODY')
</p>

<form action="@route('index.php?view=selfupdate&task=postinstall')" method="post" class="my-4 text-center">
    <input type="hidden" name="token" value="@token()">
    <button type="submit" class="btn btn-lg btn-success">
        <span class="fa fa-fw fa-check" aria-hidden="true"></span>
        @lang('PANOPTICON_SELFUPDATE_BTN_POSTINSTALL_CONFIRM')
    </button>
</form>
