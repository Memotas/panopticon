<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

defined('AKEEBA') || die;

?>
<div class="exception-summary <?= !$exceptionMessage ? 'exception-without-message' : ''; ?>">
    <div class="exception-metadata">
        <div class="container">
            <h2 class="exception-hierarchy">
                <?php foreach (array_reverse($exception->getAllPrevious(), true) as $index => $previousException) { ?>
                    <a href="#trace-box-<?= $index + 2; ?>"><?= $this->abbrClass($previousException->getClass()); ?></a>
                    <span class="icon"><?= $this->include('assets/images/chevron-right.svg'); ?></span>
                <?php } ?>
                <a href="#trace-box-1"><?= $this->abbrClass($exception->getClass()); ?></a>
            </h2>
            <h2 class="exception-http">
                HTTP <?= $statusCode; ?> <!--<small><?= $statusText; ?></small>-->
            </h2>
        </div>
    </div>

    <div class="exception-message-wrapper">
        <div class="container">
            <h1 class="break-long-words exception-message<?= mb_strlen($exceptionMessage) > 180 ? ' long' : ''; ?>"><?= $this->formatFileFromText(nl2br($exceptionMessage)); ?></h1>
        </div>
    </div>
</div>

<?php
// Build the redacted JSON report once. It feeds the JSON tab and the on-screen Environment tab. This page may render in
// a half-broken application, so a failure here must never prevent the page from showing.
try
{
    $reportEnvironment = \Akeeba\Panopticon\Library\Error\ErrorReport::collectEnvironment();
    $reportJson        = \Akeeba\Panopticon\Library\Error\ErrorReport::toJson(
        \Akeeba\Panopticon\Library\Error\ErrorReport::build(
            \Akeeba\Panopticon\Library\Error\ErrorReport::exceptionCascade($exception),
            $logger ? $logger->getLogs() : [],
            (string) $currentContent,
            $reportEnvironment
        )
    );
}
catch (\Throwable $reportError)
{
    $reportEnvironment = [];
    $reportJson        = json_encode(['error' => 'The error report could not be generated.']);
}
?>
<div class="container">
    <p class="info">
        If you are reporting this error on our GitHub project, open the <strong>JSON</strong> tab below, click
        <strong>Download JSON</strong>, and attach the saved file to your issue. Tell us exactly what you were doing
        when the error occurred. A screenshot or a PDF printout of this page will <strong>NOT</strong> be useful for
        troubleshooting. Secrets such as cookies, passwords and tokens have been removed from the JSON, but please look
        it over before you post it.
    </p>
</div>

<div class="container">
    <div class="sf-tabs">
        <div class="tab">
            <?php
            $exceptionAsArray = $exception->toArray();
            $exceptionWithUserCode = [];
            $exceptionAsArrayCount = count($exceptionAsArray);
            $last = $exceptionAsArrayCount - 1;
            foreach ($exceptionAsArray as $i => $e) {
                foreach ($e['trace'] as $trace) {
                    if ($trace['file'] && false === mb_strpos($trace['file'], '/vendor/') && false === mb_strpos($trace['file'], '/var/cache/') && $i < $last) {
                        $exceptionWithUserCode[] = $i;
                    }
                }
            }
            ?>
            <h3 class="tab-title">
                <?php if ($exceptionAsArrayCount > 1) { ?>
                    Exceptions <span class="badge"><?= $exceptionAsArrayCount; ?></span>
                <?php } else { ?>
                    Exception
                <?php } ?>
            </h3>

            <div class="tab-content">
                <?php
                foreach ($exceptionAsArray as $i => $e) {
                    echo $this->include('views/traces.html.php', [
                        'exception' => $e,
                        'index' => $i + 1,
                        'expand' => in_array($i, $exceptionWithUserCode, true) || ([] === $exceptionWithUserCode && 0 === $i),
                    ]);
                }
                ?>
            </div>
        </div>

        <?php if ($logger) { ?>
        <div class="tab <?= !$logger->getLogs() ? 'disabled' : ''; ?>">
            <h3 class="tab-title">
                Logs
                <?php if ($logger->countErrors()) { ?><span class="badge status-error"><?= $logger->countErrors(); ?></span><?php } ?>
            </h3>

            <div class="tab-content">
                <?php if ($logger->getLogs()) { ?>
                    <?= $this->include('views/logs.html.php', ['logs' => $logger->getLogs()]); ?>
                <?php } else { ?>
                    <div class="empty">
                        <p>No log messages</p>
                    </div>
                <?php } ?>
            </div>
        </div>
        <?php } ?>

        <div class="tab">
            <h3 class="tab-title">
                <?php if ($exceptionAsArrayCount > 1) { ?>
                    Stack Traces <span class="badge"><?= $exceptionAsArrayCount; ?></span>
                <?php } else { ?>
                    Stack Trace
                <?php } ?>
            </h3>

            <div class="tab-content">
                <?php
                foreach ($exceptionAsArray as $i => $e) {
                    echo $this->include('views/traces_text.html.php', [
                        'exception' => $e,
                        'index' => $i + 1,
                        'numExceptions' => $exceptionAsArrayCount,
                    ]);
                }
                ?>
            </div>
        </div>

        <?php if ($currentContent) { ?>
        <div class="tab">
            <h3 class="tab-title">Output content</h3>

            <div class="tab-content">
                <?= $currentContent; ?>
            </div>
        </div>
        <?php } ?>

        <div class="tab">
            <h3 class="tab-title">
                Environment
            </h3>
            <div class="tab-content">
                <?= $this->include('error/environment.html.php', ['environment' => $reportEnvironment]) ?>
            </div>
        </div>

        <div class="tab">
            <h3 class="tab-title">JSON</h3>
            <div class="tab-content">
                <p>
                    <button type="button" class="btn-report" id="report-json-download">Download JSON</button>
                    <button type="button" class="btn-report" id="report-json-copy">Copy</button>
                    <span id="report-json-status" role="status"></span>
                </p>
                <textarea id="report-json" readonly rows="24" spellcheck="false" style="width:100%;box-sizing:border-box;font-family:var(--font-monospace);font-size:12px;white-space:pre;overflow:auto"><?= htmlspecialchars($reportJson, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></textarea>
                <script>
                    (function () {
                        "use strict";

                        var area     = document.getElementById("report-json");
                        var status   = document.getElementById("report-json-status");
                        var download = document.getElementById("report-json-download");
                        var copy     = document.getElementById("report-json-copy");

                        var say = function (message) {
                            status.textContent = message;
                        };

                        download.addEventListener("click", function () {
                            var stamp = new Date().toISOString().replace(/[-:]/g, "").replace(/\..*$/, "");
                            var blob  = new Blob([area.value], {type: "application/json"});
                            var url   = URL.createObjectURL(blob);
                            var link  = document.createElement("a");

                            link.href     = url;
                            link.download = "panopticon-error-" + stamp + ".json";
                            document.body.appendChild(link);
                            link.click();
                            document.body.removeChild(link);
                            setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
                            say("Saved. Please attach the file to your GitHub issue.");
                        });

                        copy.addEventListener("click", function () {
                            var fallback = function () {
                                area.focus();
                                area.select();

                                try
                                {
                                    say(document.execCommand("copy") ? "Copied to the clipboard." : "Select the text and copy it manually.");
                                }
                                catch (e)
                                {
                                    say("Select the text and copy it manually.");
                                }
                            };

                            if (navigator.clipboard && navigator.clipboard.writeText)
                            {
                                navigator.clipboard.writeText(area.value).then(function () {
                                    say("Copied to the clipboard.");
                                }, fallback);
                            }
                            else
                            {
                                fallback();
                            }
                        });
                    })();
                </script>
            </div>
        </div>
    </div>
</div>
