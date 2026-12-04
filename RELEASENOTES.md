> [!NOTE]
> After upgrading, each site's Scheduled Update Summary email may be sent once more, even if its updates have not changed. The summary now includes the security level of extension updates, so Panopticon considers it different from the one it last sent. This happens only once.

## Highlights

**Security levels of Joomla! extension updates.** Joomla! 5.4.9 and later, and Joomla! 6.2 and later, let developers mark an extension update as a security release, with a level of Low, Medium, High, or Critical. Panopticon now shows that level wherever it lists extension updates, and turns the Sites Overview updates badge red when any of them is a security release. It sends a dedicated “Security Update Found” email and push notification, filters the Extension Updates and Extensions pages by security level, and states the level in Site Reports, the Scheduled Update Summary, and the MCP server. The new Security Update Override setting installs security releases at or above a chosen level automatically, overriding the update preference, “Do nothing” included. Sites need version 1.2.2 or later of the Panopticon Connector for Joomla! to report security levels. [gh-1120]

**Expiry warnings and summaries.** SSL/TLS certificate expiry warnings were never sent on MariaDB, and domain name expiry warnings were never sent at all. Monthly Site Action Summary emails were always empty. All of these work again. [gh-1117] [gh-1119]
