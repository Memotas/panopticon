> [!IMPORTANT]
> This version fixes several security issues. Please update as soon as possible.

## Highlights

**Security fixes.** Most of them matter on installations with more than one user, or where someone could get a logged-in user to click a crafted link.

* Any logged-in user could open the overview page of any site, including sites they have no access to, by changing the site ID in the URL. The unauthorised user COULD NOT take any actions; they could only see the site's information and notes.
* Through the JSON API, a user could create or modify a task which targeted sites they don't administer, or which ran as another user. Extension installation tasks also check again, before running, that the user who set them up may still install on each site. [gh-1089]
* A crafted link could send users to another site after logging in, saving, cancelling and other actions. A crafted link to the MFA method form could run script when the user clicked Cancel or Back.
* Error pages showed debugging information (stack trace, request and session data) even with debugging disabled. Full details are now shown only to Super Users, or when debugging is enabled.
* A TOTP authenticator could be saved with a wrong code, locking its user out at their next login.
* A user who knew another user's push notification endpoint could unsubscribe them.

**Site page without full page reloads.** Actions on a site's page, such as refreshing its information or taking a backup, no longer reload the whole page. The affected sections update in place and the result is shown as a notification. [gh-1106]

**Extensions view.** You can now sort by site, extension or version, filter by installed version or by extensions which are outdated or not at their highest version, and reset every filter and sort order with a single button.

**Core file integrity on the dashboard.** A new indicator shows whether a site's core files were never checked, are unmodified, have modified files, or could not be checked. [gh-1079]

**Site Reports.** Filter by one or more action types, for example to see only update installations. [gh-734]

**Easier bug reports.** The error page offers a JSON report to download and attach to a GitHub issue. Passwords, keys and other secrets are removed from it. [gh-1108]

**Self-update reliability.** A failed download, extraction or post-installation step stops the update with an error, instead of being shown as information while the update carries on. A previously downloaded package is reused only if its SHA-256 checksum matches the release. After a failed update, scheduled tasks stay paused until the update completes or a Super User resumes them. [gh-1105]

**Joomla! core updates.** Updates downloaded in parts are verified against their size and hashes; if the check fails, the update is downloaded again in one part. This needs version 1.2.0 or later of the Panopticon connector on the site.

**Push notifications** now use the standard aes128gcm encryption for new subscriptions. Existing subscriptions keep working. [gh-1095]

**For developers.** If your custom code in `user_code` uses Panopticon's cache with a closure as the callback, you must now pass an explicit cache key.

## CHANGELOG

* 🚨 Security fixes: return URLs, site access checks, JSON API task params, MFA, error page details
* ✨ Extensions: sort by site, extension or version, and filter by installed version or outdated / not-highest version
* ✨ Extensions: new button to reset all filters and sorting to the default
* ✨ Dashboard: core file integrity status indicator (never checked / OK / modified files / check failed) [gh-1079]
* ✨ Site Reports: filter by one or more action types, including update installations [gh-734]
* ✨ Error page: a JSON report to download and attach to GitHub issues, with secrets removed [gh-1108]
* ✏️ Chunked core update downloads are verified against size and hashes (connector 1.2.0+); retried in one part on failure
* ✏️ Push notifications: subscriptions use the standard aes128gcm encryption, not the legacy aesgcm [gh-1095]
* ✏️ Cache: a callback which is a closure now requires an explicit cache key
* ✏️ Error page: full details are shown only to Super Users or when debugging is enabled [gh-1108]
* ✏️ Self-update: a previously downloaded package is reused only if its SHA-256 checksum matches the release
* ✏️ Self-update: a rejected security token at the final step now asks you to finish the update instead of failing
* ✏️ Self-update: after a failed update, scheduled tasks stay paused until it completes or a Super User resumes them
* ✏️ Site page: actions and reloads no longer reload the whole page; the result is shown as a notification [gh-1106]
* 🐞 [HIGH] Dashboard: action buttons still led to a raw HTML fragment after the table auto-refreshed [gh-1088]
* 🐞 [HIGH] JSON API: tasks created or modified with `params` or `storage` were saved with NULL parameters [gh-1089]
* 🐞 [HIGH] User registration: the ALTCHA CAPTCHA never loaded or completed, so every registration was rejected
* 🐞 [HIGH] JSON API: task params could target sites the user does not administer, or run as another user [gh-1089]
* 🐞 [HIGH] Extension install tasks could run on sites the initiating user may no longer install on [gh-1089]
* 🐞 [HIGH] Any logged-in user could view the overview page of sites they had no access to
* 🐞 [MEDIUM] `selfupdate:cleanup` left all tasks paused instead of resuming them
* 🐞 [MEDIUM] Self-update: a failed download, extraction or post-install step was shown as info and the update went on
* 🐞 [MEDIUM] Listing or deleting items failed with SQL error 1064 when the table name prefix contained a hyphen
* 🐞 [MEDIUM] Return URLs such as https:///example.com could send users to another site after login or other actions
* 🐞 [MEDIUM] Cancel, save and other edit actions could send users to an external site through a crafted link
* 🐞 [MEDIUM] MFA method form: a crafted link could run script when the user clicked Cancel or Back
* 🐞 [MEDIUM] Error pages showed debug details (stack trace, request and session data) unless debugging was enabled
* 🐞 [LOW] Self-update: the success message was never shown after an update
* 🐞 [LOW] Self-update: a leftover or incomplete update package could be installed instead of downloading the update
* 🐞 [LOW] JSON API: /v1/selfupdate/install could install a leftover or incomplete update package
* 🐞 [LOW] Extensions: sorting by Site did nothing
* 🐞 [LOW] Push notifications: the VAPID contact was always noreply@example.com, not the Mail From address [gh-1094]
* 🐞 [LOW] Push notifications: one subscription with an unknown encoding held up every other pending notification [gh-1095]
* 🐞 [LOW] Push notifications: a user who knew another user's push endpoint could unsubscribe them [gh-1096]
* 🐞 [LOW] Joomla core updates: the data exchanged with the site was encrypted with code PHP 8.1 and 8.5 deprecate
* 🐞 [LOW] PHP 8.6: deprecation notice about returning from a finally block in the task runner
* 🐞 [LOW] PHP 8.6: deprecation notices about spl_object_hash() in the HTTP client and cache code
* 🐞 [LOW] Sites: an external return URL was followed when editing a site was not allowed
* 🐞 [LOW] Language switch: an external return URL was followed
* 🐞 [LOW] Sites: an external return URL was followed after saving a download key or a failed save
* 🐞 [LOW] Tasks: an external return URL was followed when removing or unpublishing a system task
* 🐞 [LOW] Users: an external return URL was followed after changing MFA or passkey settings or a failed save
* 🐞 [LOW] System Configuration: an external return URL was followed after saving
* 🐞 [LOW] MFA methods: an external return URL was followed after disabling, saving or deleting a method
* 🐞 [LOW] MFA: saving a new authentication method with an empty title caused an error
* 🐞 [LOW] MFA: after deleting an authentication method you could land on the wrong page
* 🐞 [LOW] MFA: a TOTP authenticator could be saved with a wrong code, which could lock the user out
* 🐞 [LOW] Akeeba Backup: relinking errors were shown as an informational message
* 🐞 [LOW] Akeeba Backup: PHP warning when the site could not be reached
* 🐞 [LOW] Akeeba Backup: relinking showed success when the site's Akeeba Backup could not be reached
* 🐞 [LOW] Akeeba Backup: testing the connection of an unsupported site type caused a PHP error
* 🐞 [LOW] Akeeba Backup: PHP warnings when a site's extension list had incomplete entries
* 🐞 [LOW] Dashboard: a tooltip fading out when the sites table refreshed caused a JavaScript TypeError
* 🐞 [LOW] API Tokens: help tooltips on the token form did not appear
* 🐞 [LOW] Overrides and Backup Schedules pages failed if the site was unreachable or answered with an HTTP error
* 🐞 [LOW] Overrides: an unreachable site or a site error was reported as a missing template override
* 🐞 [LOW] Backup Schedules could list another site's Akeeba Backup profiles
* 🐞 [LOW] Sites: PHP warnings when saving the Download Key of some extensions
* 🐞 [LOW] Sites: a site with an unrecognised CMS type made its pages fail with a PHP error

Legend:
* 🚨 Security update
* ‼️ Important change
* ✨ New feature
* ✂️ Removed feature
* ✏️ Miscellaneous change
* 🐞 Bug fix
