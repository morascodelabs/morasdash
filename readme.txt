=== MorasDash ===
Contributors: morascode
Tags: invoice, gst, upi, billing, email
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 4.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Invoicing for small businesses: GST invoices with PDF, UPI and PayPal.me links, email sending, customers, two-factor sign-in and site security checks.

== Description ==

MorasDash helps small businesses create invoices and get paid, from inside WordPress.

* Unlimited invoices with PDF, amount in words, templates and coupons.
* GST for India: CGST, SGST and IGST, HSN or SAC codes, and invoice numbers that follow the financial year.
* Multi-currency invoices.
* UPI link, UPI QR code and PayPal.me link.
* Email sending through WordPress mail, SMTP, SendGrid, Mailgun, Postmark, Resend, Amazon SES, Gmail or Outlook, with a block-based email builder.
* Customers from WordPress users, typed entries, or an optional read-only external database.
* Security checks, login protection and two-factor sign-in.
* Database backup download and an activity log.
* A setup wizard, dark and light mode.

= External services =

This plugin contacts a service only when you set it up:

* **Email providers** you choose (SendGrid, Mailgun, Postmark, Resend, Amazon SES, Google Gmail API, Microsoft Graph for Outlook) receive the email and attachments you send. See each provider's terms and privacy policy.
* **Google and Microsoft sign-in** (optional) send you to the provider to approve sending email on your behalf.
* **An external customer database** (optional) is read with the host and read-only user you enter. Use a read-only database user.
* **api.wordpress.org** is asked for the official checksums of your WordPress version, only when you run a core file check.

No data is sent anywhere until you configure and use these features.

= Data kept on uninstall =

Settings, saved keys, connection tokens and two-factor data are removed when you delete the plugin. Invoices, customers, coupons and the activity log are financial records, so their database tables are kept.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`, or install it from Plugins, Add New.
2. Activate it.
3. Follow the setup wizard that opens after activation.

== Frequently Asked Questions ==

= Does it need an account? =
No.

= Where are my API keys stored? =
Encrypted in your WordPress database. They are never shown again after you save them.

== External services ==

MorasDash contacts an outside service only when you choose that service for sending email. Nothing is sent until you set it up, and nothing is ever sent to Morascode.

**Gmail (Google).** If you connect Google, MorasDash sends each invoice or reminder email you trigger to Google's Gmail API so it can be delivered, and exchanges sign-in tokens with Google. Data sent: the recipient address, subject, message and any attached invoice PDF, plus the client ID, client secret and tokens needed to sign in. You must tick an agreement on the screen before you connect. Endpoints: accounts.google.com, oauth2.googleapis.com, gmail.googleapis.com. [Google Terms](https://policies.google.com/terms), [Google Privacy Policy](https://policies.google.com/privacy). Use of information received from Google APIs adheres to the Google API Services User Data Policy, including the Limited Use requirements.

**Outlook / Microsoft 365 (Microsoft).** If you connect Microsoft, MorasDash sends each invoice or reminder email you trigger to the Microsoft Graph API so it can be delivered, and exchanges sign-in tokens with Microsoft. Data sent: the recipient address, subject, message and any attached invoice PDF, plus the client ID, client secret and tokens. You must tick an agreement before you connect. Endpoints: login.microsoftonline.com, graph.microsoft.com. [Microsoft Services Agreement](https://www.microsoft.com/servicesagreement), [Microsoft Privacy Statement](https://privacy.microsoft.com/privacystatement).

**SendGrid, Resend, Postmark, Mailgun.** If you enter an API key for one of these as your mail sender, MorasDash sends each email you trigger (recipient, subject, message, attached invoice PDF) to that service's API. Endpoints: api.sendgrid.com, api.resend.com, api.postmarkapp.com, api.mailgun.net. See each provider's terms and privacy policy: [SendGrid](https://www.twilio.com/en-us/legal/tos), [Resend](https://resend.com/legal/terms-of-service), [Postmark](https://postmarkapp.com/terms-of-service), [Mailgun](https://www.mailgun.com/legal/terms/).

**Your own SMTP server.** If you enter SMTP details, emails go to the server you named.

== Changelog ==

= 4.1.0 =
* GST states are chosen from a list with their GST codes. CGST and SGST or IGST is now decided from state codes, so "KA", "Karnataka" and a Karnataka GSTIN all count as the same state.
* Customer GSTIN for B2B invoices, checked for typos. It is printed on the invoice and kept on customer records and external database imports.
* Invoices print "Place of supply" with the state code. A customer outside India can be marked as an export.
* Your GSTIN is checked for typos and must match your state.
* Exports: add your LUT (ARN and financial year) to the invoice template. Invoices to customers outside India are then zero-rated under the LUT, or charged IGST without one; each invoice can choose. The Rule 46 export endorsement, LUT number and country of destination are printed.
* Invoices from a seller without a GSTIN are titled "Invoice" and say the supplier is not registered under GST.
* GST rates up to 40% are accepted (GST rate changes of 22 September 2025).
* Invoice numbers restart each financial year (India time), are taken atomically, and stay within 16 characters.
* Composition scheme: titled "Bill of Supply" with the required wording, no GST, sales within your state only.
* Quantities may have decimals and a unit (2.5 hrs, 1.25 kg). Optional round-off to the nearest rupee.
* Foreign-currency invoices take an exchange rate; the PDF and GST summary show rupee values.
* Cancel an unpaid invoice with a reason: the number stays used and it leaves totals, reminders and GST.
* Reverse charge invoices: GST shown, payable by the customer. Every tax invoice states whether reverse charge applies.
* Fix: an invoice that charged no GST (export under LUT, composition) no longer shows GST on its PDF.
* Payments: record part payments with date, method (UPI, NEFT, cash...), UTR and TDS deducted by the customer. Invoices show what is still owed. Gateway and WooCommerce payments are recorded the same way, once each.
* TDS deducted by customers, by quarter and section, to check against Form 26AS / AIS.
* E-invoice (manual): add the IRN, acknowledgement and signed QR after creating the invoice; the PDF prints them. With turnover above Rs 5 crore, B2B and export invoices without an IRN are flagged; above Rs 10 crore, the 30-day reporting limit is flagged.
* App access (REST API morasdash/v1): the MorasDash app connects with an application password you approve, kept on your device. Summary, updates, backups (list and take one), security checks, activity, invoices, customers and recording payments. Allowed web app addresses and an on/off switch under Settings.
* MorasDash app: install this site as an app on your phone or computer (MorasDash, App). Home, invoices with search and record payment, updates, backups, security and activity. Administrators only; only the app's own files are kept offline.

= 4.0.1 =
* Fix: database backups no longer replace every % in your data with a placeholder code.
* Fix: invoice totals and counts on Overview and Invoices now include every invoice, not only the latest 200.
* Overview is now limited to administrators, because it shows money figures.

= 4.0.0 =
* The free plugin is now MorasDash. Paid features moved to the separate MorasDashPro add-on.
* Local database backups, 30-day activity log.

= 3.1.0 =
* Setup wizard, redesigned screens, dark and light mode.
