# Changelog

## Unreleased

## 2.0.0-rc.6

- Changed: with the newest Simplify, its settings are one page in the Admin menu, Settings › Plugins › Hosting, with the ticket settings folded. Tickets themselves are under Plugins.
- Changed: on a phone the ticket list shows the subject, the server and the status, so no word is cut into letters.

## 2.0.0-rc.5

- Changed: with the newest Simplify, its settings stand at their subject in the Admin menu: Billing under Connections, Tickets under People with a gear for the ticket settings, and the start page for admins under Start page & maintenance.
- Changed: with tickets on, everyone's account menu has one line for help, My tickets, with the support link on that page.
- Fixed: when a ticket was assigned to someone whose account is gone or who no longer handles tickets, nobody heard of the customer's reply, and Status and Priority of that ticket could not be saved. Everyone of support is told now, and the ticket counts as not assigned (HO-B7).

## 2.0.0-rc.4

- Changed: the ticket item in a server's menu is now called Tickets, so it no longer looks like the Support link in the account menu.
- Fixed: in a ticket in Admin, Status, Priority and Assigned to were stored as soon as you picked them. They now show "Changes made" and are stored with Save, like every other page.
- Fixed: a subuser who opened a ticket from My tickets could only pick "No server". The servers they help with are listed now too.
- Without Simplify, Hosting's settings now show "Changes made" with Discard and Save too, and ask before you leave with unsaved changes.

## 2.0.0-rc.3

- Changed: updates come from pelican.dev, the Pelican Hub's new address. Panels with the Hub key get beta updates again.
- For developers: the list of connections between Simplify's plugins (`docs/koppelingen.md`) and its check are in this repository too. Nothing looks or works different.

- Cleaned up: Hosting now uses only Simplify's public add-on API. Admins of a panel with more than one node still start on Pelican's Health page once per session with host mode on; an admin who may not open Health starts on the Admin page. A check guards that Hosting names no internal class of Simplify.

## 2.0.0-rc.1

- First release candidate of 2.0.0.
- Tickets: a customer writes at most ten messages in ten minutes, new tickets and replies together. After that the form says "You are sending messages very fast. Try again in a few minutes." Before, one customer could send tickets and replies without end, each with three screenshots and an email to support. Support is not limited.
- Fixed: the email about a ticket or a reply showed the writer's text as Markdown, so `[text](address)` became a link and `![](address)` a picture from another site. The email now shows the text exactly as it was typed.

## 2.0.0-beta.20

- Tickets: screenshots (up to three images per message, downloadable only by the customer and support), and emails for new tickets, replies and answers with the panel's mail settings (**Send emails**, on by default). A panel without working mail still saves every ticket.

## 2.0.0-beta.19

- Tickets: customers ask questions from **Support** on their server or **My tickets** in the account menu, with a priority, your own categories and optionally the last 100 console lines. Support answers in **Tickets** in Admin, with internal notes, status, priority and assignment. Root admins and roles with **Ticket › Handle** handle tickets. Notifications go to the bell and, with Simplify's push, to phones. Off until you turn it on in the settings.
- The setting "Open in host mode" is now called "Start admins on the Admin page", and the add-on's description no longer speaks of host mode.

## 2.0.0-beta.15

- A billing link with `{external_id}` is left out for a server without an external id (one made in the panel itself). Before, "Upgrade this server" and "Pay invoice" opened a link that ended in `id=`.
- The help of **Open in host mode** says what the setting does: admins of a panel with more than one node start on Simplify's Admin page, once per session.
- Checks: the panel smoke also runs on Pelican 1.0.0-rc.4.

## 2.0.0-beta.10

- Released together with Simplify 2.0.0-beta.10, which runs the new code right after an update (no "Unable to find component" error).

## 2.0.0-beta.5

- The browser no longer fills a saved user name into the link fields, which made Save fail.
- With Simplify 2.0 the settings are in Simplify settings › Add-ons, and Hosting no longer has its own item in the admin menu. Without Simplify, nothing changes.
- Uninstalling keeps the hoster's settings: installing again brings them back.
- Checks: PHPStan (level 5) runs in CI, with no findings left. CI also tests the update from 2.0.0-beta.1 with every setting filled in, uninstalling and installing again, and going back to the previous release.

## 2.0.0-beta.4

- Version aligned with Simplify 2.0.0-beta.4.

## 2.0.0-beta.2

- First version on the Hub, as a beta. The same as 2.0.0-beta.1.

## 2.0.0-beta.1

- First version on the Hub.
- With Simplify 1.5.6 and newer, "Open in host mode" makes admins of a panel with more than one node start on Simplify's Admin page (Pelican's Health page), once per session. With older Simplify versions it opens Simplify's host mode as before.

## 1.0.4

- Pick your billing system (WHMCS, Paymenter or Blesta) and enter its address: Hosting fills in the billing, client area and order links. You can still change them.
- A suspended server offers its customer Pay invoice (the billing link) instead of Upgrade this server. Simplify 1.5.5 and newer show it on the server's card; with older versions nothing changes there.

## 1.0.3

- With a Simplify version newer than 1.5.1, Client area is back as an icon in Simplify's account menu, as in PelicanSimplify 0.7.0. With older versions nothing changes.

## 1.0.2

- The settings page no longer scrolls as a whole page with Simplify 1.5: the form scrolls under the page title.

## 1.0.1

- Simplify 1.3's setup now also asks for your billing, client area and order links and the host mode default, so a new panel is set up in one go. On older Simplify versions, or without Simplify, nothing changes.

## 1.0.0

First version. The hosting settings of Simplify 1.0 moved here.

- **Billing link** per server: "Upgrade this server", with `{uuid}` and `{external_id}` filled in.
- **Client area** in everyone's account menu, and **Order a server** for customers.
- **Host mode** as the default for admins of a panel with more than one node (with Simplify).
- With Simplify, customers get a greeting with these links above their servers.
- Takes over the hosting settings of Simplify 1.0 once.
- In the Simplify group of Pelican's admin menu, with the other Simplify add-ons.
