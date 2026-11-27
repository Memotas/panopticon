<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

defined('AKEEBA') || die;

/** @var \Akeeba\Panopticon\View\Selfupdate\Html $this */

$isSuper = $this->container->userManager->getUser()->getPrivilege('panopticon.super');
?>
<div class="alert alert-warning mt-3 mx-2" id="selfupdate-tasks-paused" role="alert">
    <h4 class="alert-heading">
        <span class="fa fa-fw fa-pause-circle" aria-hidden="true"></span>
        @lang('PANOPTICON_SELFUPDATE_LBL_TASKS_PAUSED_HEAD')
    </h4>
    <p class="mb-0">
        @lang('PANOPTICON_SELFUPDATE_LBL_TASKS_PAUSED_BODY')
    </p>
    @if ($isSuper)
        <form action="@route('index.php?view=selfupdate&task=resumetasks')" method="post" class="mt-3">
            <input type="hidden" name="token" value="@token()">
            <button type="submit" class="btn btn-warning" id="selfupdate-resume-tasks">
                <span class="fa fa-fw fa-play" aria-hidden="true"></span>
                @lang('PANOPTICON_SELFUPDATE_BTN_RESUME_TASKS')
            </button>
        </form>
    @endif
</div>
