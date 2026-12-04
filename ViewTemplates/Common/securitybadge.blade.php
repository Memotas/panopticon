<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

defined('AKEEBA') || die;

use Akeeba\Panopticon\Library\Enumerations\ExtensionSecurityLevel;

/**
 * Renders the security level badge of an available extension update. Renders nothing when the level is NULL.
 *
 * Level 0 is not a security release (Joomla stores 0 for unmarked updates), so fromMixed() turns it into NULL and nothing
 * is rendered. Never use a truthiness test on the level.
 *
 * @var  int|ExtensionSecurityLevel|null  $level  The security level.
 */

$securityLevel = ($level ?? null) instanceof ExtensionSecurityLevel
	? $level
	: ExtensionSecurityLevel::fromMixed($level ?? null);
?>
@if ($securityLevel !== null)
<span class="badge {{ $securityLevel->badgeClass() }}">
	<span class="fa fa-shield-halved" aria-hidden="true"></span>
	{{{ sprintf($this->getLanguage()->text('PANOPTICON_EXTSECURITY_LBL_BADGE'), $this->getLanguage()->text($securityLevel->languageKey())) }}}
</span>
@endif
