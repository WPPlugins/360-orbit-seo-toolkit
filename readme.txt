=== 360 Orbit SEO Toolkit ===
Contributors: joergliwa
Tags: seo, sitemap, schema, redirects, meta description
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.1.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

SEO without ads in your dashboard: meta tags, sitemaps, schema, redirects, 404 monitor, content analysis and import from other SEO plugins.

== Description ==

SEO Toolkit does the SEO work a website needs and stays quiet otherwise: no upsell boxes outside its own pages, no account, no credits, no tracking. Every module can be switched off on its own, and a module that is off costs nothing.

**Titles and meta tags**

* Title, meta description, canonical, robots (noindex, nofollow and the advanced directives), Open Graph and X cards for posts, pages, custom content types, categories, tags, authors and archives.
* Templates per content type and taxonomy with variables such as %title%, %sep%, %sitename%, %excerpt% and %cf_…% (custom fields).
* "SEO" sidebar in the block editor with a search result preview for desktop and mobile (length in pixels, as Google cuts it), a social preview and the advanced settings. Fields in the classic editor, on category and tag screens and in user profiles.
* "SEO" menu in the admin bar: is this page indexable, and if not, why.
* Verification codes for Google, Bing, Pinterest and others; REST field `wp360_seo` for headless sites.

**XML sitemaps, robots.txt, llms.txt, IndexNow**

* Sitemap index at /sitemap_index.xml with images; only pages that may appear in search results (no noindex, no drafts, no canonical pointing elsewhere). /wp-sitemap.xml and /sitemap.xml redirect to it, so a sitemap registered with another SEO plugin keeps working.
* Cached and refreshed on every change, fast even with 100,000 posts.
* robots.txt additions with a check of your own lines, one switch per AI crawler (GPTBot, ClaudeBot, Google-Extended and others).
* llms.txt for AI services, sitemap for visitors as block and shortcode.
* IndexNow for Bing, Yandex and others (off by default, see External services).

**Structured data (schema)**

* One connected JSON-LD graph per page: organization or person, website, web page, article, author, main image, breadcrumbs.
* Breadcrumbs as block, shortcode and PHP function, including `yoast_breadcrumb()` for themes built for Yoast.
* Main category, FAQ block with FAQPage schema, profiles for search engines (sameAs).
* Works with WooCommerce: its product schema stays, duplicates are removed (SEO Toolkit Pro replaces it with an extended product schema).

**Redirects and 404 monitor**

* Redirects with 301, 302, 307, 308, 410 and 451, loop check, test tool and hit counter. Patterns (/old/* to /new/$1) and regular expressions with a time limit and a preview of the matches, up to 200 active pattern rules; imported pattern rules keep working. Without redirects the module adds no database query; with 10,000 redirects it is one indexed query per request.
* A redirect is created automatically when the address of published content changes (sub pages included, no chains).
* 404 monitor without IP addresses and without query strings; typical attack probes are hidden; one click turns an entry into a redirect.

**Content analysis**

* Any number of keywords with synonyms; checks for title, description, slug, first paragraph, headings, links, images and length, each with an explanation.
* Readability for German (Wiener Sachtextformel, Amstad) and English (Flesch), long sentences, passive voice, paragraph length; "Show in text" marks the passage. Works in the block editor and the classic editor.
* Results in the post lists with filters; warning when a main keyword is already used by another post.

**AI suggestions (WordPress 7.0 or later)**

* "Suggest" buttons for SEO title, meta description, social title and description in the block editor and the classic editor, and for the alt text of images (image block, media library). Three suggestions in the language of the post, with the length shown; one click puts a suggestion into the field, nothing is saved before you save.
* Uses the AI provider you connect once for the whole website under Settings → Connectors (for example with the plugin "AI Provider for Anthropic"). SEO Toolkit stores no API key, has no credits and needs no account with us. Off by default, a limit per user and hour protects against unexpected costs.

**Switching from another SEO plugin**

Import from Yoast SEO (also Premium), Rank Math, All in One SEO (4.x and 3.x), SEOPress, The SEO Framework, Slim SEO and the redirects of Redirection: titles, descriptions, canonical, robots, social fields, keywords, settings and redirects. With a dry run that counts exactly what the import will take over, batches that can be resumed, a report as CSV and undo. The data of the other plugin is never changed.

= Free vs. Pro =

Everything above is free. **SEO Toolkit Pro** adds:

* Schema types per post: product, event, recipe, job posting, review, software, video, course, book, service, person, organization; required fields checked as you type, incomplete types are not output; templates per content type, category or page template with values from custom fields (ACF, Meta Box, Pods); your own JSON-LD.
* Redirect groups that can be switched off as a whole, CSV import and export, merging of chains; 404 monitor with retention, exclusion list and export.
* News sitemap for Google News and video sitemap for YouTube, Vimeo and media library videos.
* Internal link suggestions in the editor from a local index, list of orphaned content, and a site audit of the whole website (duplicate titles, images without alt text, broken internal links, redirect chains and more) without any external requests.
* Bulk editing: SEO titles, descriptions, focus keywords and noindex of many posts and terms in one table with filters (missing, too long, too short, duplicate); AI suggestions for many posts at once through the AI connection of WordPress; CSV export and import with dry run and undo; WP-CLI `wp seo-toolkit meta export|import|undo`.
* WooCommerce extended: one product schema for Google merchant listings with GTIN (from the WooCommerce field), MPN, brand, condition, sale price end, variants as product group, reviews, shipping costs and delivery time, return policy of the shop; hidden products on noindex and out of the sitemap; variables %wc_price%, %wc_sku%, %wc_brand%.
* Local SEO: one or several locations with address, phone, coordinates, opening hours (also past midnight and 24 hours), special hours and departments; LocalBusiness schema with about 70 business types; blocks and shortcodes "Address" (with a route link, no embedded map), "Opening hours" and "Open now" (works with page caches); WP-CLI `wp seo-toolkit local list|export|import`.
* Export and import of all settings, updates via 360wporbit.com.

Pro is available at [360wporbit.com](https://360wporbit.com).

= Honest limits =

* The analysis gives guidance, not a guarantee of rankings. There is no "100 %" score to chase.
* Readability formulas exist for German and English only. Other languages get the SEO checks without readability.
* Google no longer shows FAQ rich results in search (since May 2026). The FAQ block still marks up the questions for visitors, other search engines and AI services.
* External links are not checked; the site audit checks internal links against your own database only.
* No Google Search Console connection and no rank tracking.

== Installation ==

1. Install the plugin under *Plugins → Add New* (search for "360 Orbit SEO Toolkit"), or upload the ZIP under *Plugins → Add New → Upload Plugin*.
2. Activate the plugin. The setup assistant asks for a few details (who runs the website, logo, social profiles, what search engines may index) and shows which other SEO plugins it found; their data is taken over under *Import*.
3. Check the overview under *360 WP Orbit → SEO Toolkit*: it shows what is active and runs a self-test.

If another SEO plugin is active, SEO Toolkit outputs nothing on the website until you deactivate it, so nothing is doubled. The settings stay reachable.

== Frequently Asked Questions ==

= Does it slow down my website? =

The modules are built to add as few database queries as possible: titles and meta tags use data WordPress loads anyway, sitemaps come from a cache, redirects cost nothing without redirects. Switch off what you do not need under *Modules*.

= I use Yoast SEO or Rank Math. How do I switch? =

Install SEO Toolkit, open the tab *Import*, run the dry run and then the import. Deactivate the other plugin afterwards. Your sitemap address stays the same (/sitemap_index.xml), and imported redirects keep working.

= Can I undo an import? =

Yes. The last import can be undone in the tab *Import*; it restores every field and setting it changed.

= Does the plugin send data to other servers? =

Not without your action. See External services: IndexNow only after you switch it on, AI suggestions only when you click "Suggest" and only through the AI connection you set up in WordPress. SEO Toolkit Pro additionally checks the licence and updates at 360wporbit.com and, if you switch it on for the video sitemap, asks YouTube or Vimeo for video details.

= What happens when I uninstall the plugin? =

The SEO fields of your posts and your redirects stay in the database, so you can reinstall without losing work. If you switch on "Remove all SEO data when deleting the plugin" under *General*, everything is removed.

= Can I switch the plugin off quickly? =

Add `define( 'WP360_ST_DISABLE', true );` to wp-config.php. SEO Toolkit then outputs nothing on the website; the backend stays usable. `WP360_ST_DISABLE_REDIRECTS` switches off only the redirects.

= Is there WP-CLI support? =

Yes: `wp seo-toolkit` with the sub commands self-test, sitemap, indexnow, redirects, 404, analysis and import (Pro additionally: links, audit, redirects import/export).

= Which languages is the backend available in? =

The backend follows the language set in WordPress. Translations are provided through translate.wordpress.org and you are welcome to contribute one for your language.

= Liability? =

This plugin is provided without any warranty ("as is"). The developer assumes no liability for data loss or damage arising from its use. Taking a full backup before use is strongly recommended.

== External services ==

The free plugin can connect to one external service, IndexNow, and can hand content to the AI provider you connected in WordPress. Both are switched off by default. After activation alone the plugin contacts no server.

= AI suggestions through the AI connection of WordPress (off by default) =

SEO Toolkit does not connect to an AI provider itself. It uses the AI Client of WordPress (WordPress 7.0 or later); WordPress sends the request to the AI provider you set up under Settings → Connectors, with the API key you entered there.

* **What is sent:** for a title, description or social text: the post title, the text of the post (at most 6,000 words, also unsaved changes), the focus keyword, the name of the website and the language. For an alt text: the image (as a file, at most 5 MB) and its file name. Never user names, email addresses or comments.
* **When:** only when a user with the right "Use AI suggestions" clicks "Suggest" or "Test connection". Nothing is sent when saving, publishing, importing or in the background. For private and password-protected posts the user is asked first.
* **Terms and privacy:** those of the AI provider you connected in WordPress (for example Anthropic: https://www.anthropic.com/legal/commercial-terms and https://www.anthropic.com/legal/privacy).

= IndexNow (off by default) =

When you switch on IndexNow under *SEO Toolkit → Sitemaps*, the plugin reports the addresses of new, updated and trashed pages to the IndexNow service at https://api.indexnow.org/indexnow, which passes them on to participating search engines such as Bing, Yandex, Seznam and Naver.

* **What is sent:** the host name of your website, the addresses (URLs) of the changed pages, a random key created by the plugin and the address of the key file. No content, no personal data.
* **When:** after publishing, updating or trashing a page or post that may appear in search results, and when you run `wp seo-toolkit indexnow submit`. The same address is sent at most once every 10 minutes. Nothing is sent on staging copies, while search engines are discouraged, outside the production environment or for noindex pages.
* **Terms and privacy:** https://www.indexnow.org/terms and https://www.indexnow.org/faq

= SEO Toolkit Pro only =

* **Licence and updates (360wporbit.com):** SEO Toolkit Pro checks its licence and looks for updates at https://360wporbit.com. Sent for the licence check: the licence key, the product name, a random installation ID, the address and name of the website and the versions of WordPress and the plugin. Sent for the update check: the licence key, the product name and the versions of WordPress and PHP. The licence is checked when you activate it and then again when its lease of about six hours runs out; updates are checked when WordPress looks for updates (at most once an hour). [Privacy policy](https://360wporbit.com/datenschutz)
* **oEmbed of YouTube and Vimeo (off by default):** for the video sitemap, SEO Toolkit Pro can ask youtube.com or vimeo.com for title, preview image and length of an embedded video when a post with a new video is saved. Sent: the address of the video. Each video is asked for once. [YouTube terms](https://www.youtube.com/t/terms), [Google privacy policy](https://policies.google.com/privacy), [Vimeo terms](https://vimeo.com/terms), [Vimeo privacy policy](https://vimeo.com/privacy)

== Screenshots ==

1. Overview: what search engines see, self-test and the most frequent 404 errors.
2. Titles & meta: templates per content type with variables.
3. Block editor: search result preview for desktop and mobile with length in pixels.
4. Block editor: content analysis with keywords, SEO checks and readability.
5. Sitemaps: sitemap index, robots.txt with AI crawler switches, llms.txt and IndexNow.
6. Redirects: a new redirect with status code, target and options; loops are rejected.
7. Import: switch from Yoast SEO, Rank Math and others with dry run and undo.

== Changelog ==

= 1.1.3 =
* Security: all database queries of the redirects, the 404 monitor, the import and the sitemaps are fixed statements with placeholders for every value, table and column name (wpdb::prepare()); no query parts are put together from variables any more.

