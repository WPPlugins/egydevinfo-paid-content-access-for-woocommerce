=== EgyDevInfo Paid Content Access for WooCommerce ===
Contributors: egydevinfo
Tags: woocommerce, courses, paid content, video, digital products
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.8.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Sell lessons, courses or workshops in WooCommerce. Access opens when the order is completed, for a lifetime or a set number of days.

== Description ==

EgyDevInfo Paid Content Access connects WooCommerce products to paid content. A customer buys a product, and once the order is paid, the content linked to that product opens in their account.

Each paid item can include:

* Videos from YouTube (unlisted), Vimeo, or your own video files, shown as tabs (one video at a time, with Previous and Next buttons).
* Private videos: upload a video from the item editor and it is kept in a private folder with no public address. It plays only for logged-in customers who bought the item, and only in a video player on the item page.
* HTML tools (interactive pages you upload). Each tool has an "Open in a new tab" button on its card and can also be shown inside the page.

Access rules:

* **Lifetime:** access stays open.
* **Timed:** access lasts a set number of days. If the customer buys again before it ends, the new days are added after the remaining time.
* **Refunded, cancelled or failed orders** remove the access that came from that order.
* **Manual access:** an administrator can grant or remove access for a customer, for example for payments received outside the site.

Access is checked on the server for every page and every tool file. Tool files are stored in a protected folder and are not reachable by direct link. Tool pages are never cached, and they only open for customers with access.

Works with any WooCommerce payment gateway. The plugin reacts to the order status, so it does not depend on one payment provider.

= Requirements =

* WooCommerce (the plugin does not run without it).
* Lessons, courses or workshops are shown on your own site. The plugin does not provide a course-building editor.

== Installation ==

1. Upload the plugin or install it from the Plugins screen, then activate it.
2. Go to Paid content and add an item. Choose the WooCommerce product that unlocks it.
3. Choose the access type: lifetime, or timed with a number of days.
4. Add videos (a name and a link for each; pick uploaded files with the Media Library button) and upload HTML tools if needed.
5. Publish the item. Customers see it under My Account > My paid content once access is active.

== Frequently Asked Questions ==

= What does a visitor see before buying? =

The item's featured image and excerpt (set them on the item's edit screen), followed by the login prompt. Nothing from the videos or tools is shown.

= Can customers buy without an account? =

No. Access is linked to a customer account, so the checkout must create or use an account. Guests who pay are not granted access and see a note on the order.

= Does the plugin work with WooCommerce Subscriptions? =

Not in this version. Recurring payments are planned as a separate integration. For now, use a one-time product.

= Which video providers are supported? =

YouTube (unlisted videos are supported by their ID) and Vimeo (numeric ID). Other providers are not supported yet.

= Can I host the videos myself? =

Yes. Use the provider `hosted` with a full https link to an .mp4, .m4v, .webm or .ogv file on your own site. Use H.264 video and AAC audio in an MP4 file with fast start (web optimized) so playback starts quickly. A .mov file is not accepted; convert it first.

Files linked this way sit in your normal uploads folder, so anyone who has the direct file link can open it without logging in. For videos that must stay private, use the "Upload video" button (see below) or unlisted YouTube or Vimeo.

= How is this different from a WooCommerce downloadable product? =

A downloadable product gives the customer a file to keep. This plugin opens a page on your site with videos and tools, only while the customer has access: for life or for a set number of days. Access is added when the order is Completed and removed when it is refunded, cancelled or fails.

= Can a customer share a tool file? =

The tools are protected from direct links, but a customer who has access can still copy what they see on screen. No plugin can prevent that completely.

= What happens to a tool file when I delete it from an item? =

The file is removed from the protected folder.

= What happens when the plugin is deleted? =

The plugin removes its own settings, access records, items, uploaded tool files and private videos (its folder in uploads). Deleting it cannot be undone.

= Can customers download the videos? =
Private videos are streamed only to logged-in customers who bought the item, and the file itself has no public address, so a link cannot be shared. A customer who is watching can still save what their browser receives or record their screen; no website can fully prevent that.

= How do I add a protected video? =
Open the item, press "Upload video" on a video row and choose the file. (You can also put files in wp-content/uploads/egydevinfo-paid-content-access-for-woocommerce/videos/ with File Manager or SFTP and pick them from the "Private file" list.)

== External services ==

The plugin itself sends no data to any outside service. Two video services are used only when you add a YouTube or Vimeo video to an item:

**YouTube** (by Google) plays YouTube videos inside the item page. When a customer who has access opens the item page and shows a tab with a YouTube video, their browser loads the player from www.youtube-nocookie.com. YouTube receives the video ID, the address of the page, the visitor's IP address and browser details, and may set its own cookies when the video is played. Nothing is sent to YouTube for items without YouTube videos, or for visitors without access.
Terms of service: https://www.youtube.com/t/terms
Privacy policy: https://policies.google.com/privacy

**Vimeo** plays Vimeo videos inside the item page in the same way. When a customer who has access shows a tab with a Vimeo video, their browser loads the player from player.vimeo.com. Vimeo receives the video ID, the address of the page, the visitor's IP address and browser details, and may set its own cookies.
Terms of service: https://vimeo.com/terms
Privacy policy: https://vimeo.com/privacy

In the item editor, each YouTube or Vimeo row also shows a link to the video on that site. It only opens if the administrator clicks it.

Private videos, files linked from your own site and HTML tools load from your own site only.

== Privacy ==

This plugin does not send data to any external service by itself (see External services for YouTube and Vimeo videos).

To check that the private videos folder is closed to the web, the item editor requests a small test file from your own site, at most every few hours. This request goes to your own site only.

The plugin stores, in the WordPress database, the access record for each customer and item (item ID, source, order ID, grant time and expiry time).

== Upgrade Notice ==

= 0.8.0 =
Tools and private videos move to a new folder in uploads the first time an administrator opens the dashboard after the update. Back up wp-content first.

== Changelog ==

= 0.8.0 =
* Files now live in one folder inside uploads, named after the plugin: wp-content/uploads/egydevinfo-paid-content-access-for-woocommerce/ (tools/ and videos/), one per site on multisite. Existing tools and private videos are moved there automatically the first time an administrator opens the dashboard after the update.
* Stored tools and videos get a random part in their file name, so a file address cannot be guessed.
* HTML tools are saved directly by the plugin. The site's list of allowed upload types is no longer changed while a tool is uploaded.
* The web check of the private folder reports "unknown" (not "closed") for a folder it cannot test.
* New External services section in this readme (YouTube and Vimeo).

= 0.7.4 =
* Code cleanup after a Plugin Check run: the uninstall routine no longer leaves variables in the global scope, and read-only requests that cannot carry a nonce (the video player request, the notice message) are documented in the code. No change in behavior.

= 0.7.3 =
* Fix: access opened as soon as an order was "Processing", before the payment was confirmed. Access now opens only when the order is Completed. Orders that contain only paid content products complete by themselves when the payment gateway confirms the payment. Moving an order back to Pending, On hold or Processing removes the access it gave.

= 0.7.2 =
* Fix: uploading a video whose file name has Arabic letters, symbols or a very long name failed with "Upload failed: type". Names are now cleaned automatically, and upload errors say what went wrong.

= 0.7.1 =
* Harder to save protected videos: the long-press/right-click "Download video" menu is removed, and the video file is only sent to a real video player on the item page, not to download menus or pasted addresses.

= 0.7.0 =
* Upload videos straight from the item editor with the "Upload video" button. Large files are sent in small pieces, so the server upload limit does not matter, progress is shown, and an interrupted upload resumes. Uploaded videos are private.

= 0.6.0 =
* Protected videos: video files kept in a private folder can only be played by customers who bought the item. The file has no public address, and the player checks access on every request. The item editor warns if the folder can still be opened from the web.

= 0.5.0 =
* Hosted videos show a big play button in the middle and a picture (the item's featured image) instead of a black screen before they play. Themes can change the picture with the egydevinfo_pc_video_poster filter.

= 0.4.0 =
* Videos are now edited as a list: a name and a link per video, an "Add a video" button, up/down/remove buttons, and a Media Library picker. The old one-line-per-video text box is gone; videos you already saved are kept.

= 0.3.4 =
* Logging in from the item page now happens on the page itself: a wrong password shows a message right there with a link to create an account. WordPress's own login screen is no longer used.

= 0.3.3 =
* The login form is now on the item page itself instead of a link to the login page. Visitors return to the content after logging in.

= 0.3.2 =
* The login card now comes first on the item page, above the description. Rounded cards and buttons, and an "or" divider between Google sign-in and the email login.

= 0.3.1 =
* The item page is no longer empty for visitors without access: it shows the item's featured image and excerpt, then the login prompt (or a link to the product for a logged-in customer who has not bought it).
* Paid items now support a featured image and an excerpt. Themes can replace the block with the egydevinfo_pc_locked_intro filter.

= 0.3.0 =
* Videos now show as tabs with Previous and Next buttons. Switching tabs stops the video that was playing. Without JavaScript the videos are listed one under the other.
* Each tool is a card with an "Open in a new tab" button that stays visible before and after the tool is shown inside the page.
* New modern layout for the item page, follows the theme's accent colour.

= 0.2.8 =
* Added a self-hosted video option (provider "hosted"): a full https link to an .mp4, .m4v, .webm or .ogv file on this site, played with the native player.

= 0.2.2 =
* Renamed from EgyDevInfo Workshops to EgyDevInfo Paid Content Access for WooCommerce.
* Added the item page, the My paid content account tab, the protected HTML tool upload, the video embeds, and manual access grants.
* Added an optional login prompt that uses the EgyDevInfo Sign In with Google button when that plugin is active.

= 0.1.0 =
* Initial internal version: access rules and order status handling.
