<?php
/**
 * Copied into the web root by run.sh and requested once over HTTP, to prove that the notice collector is alive. It
 * raises one notice of a known message; run.sh then looks for it in the log.
 */
trigger_error('E2E collector probe', E_USER_NOTICE);
echo 'probe done';
