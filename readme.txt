=== LangDesk: Translation Roles for Polylang ===
Contributors:      wolinka
Tags:              polylang, multilingual, translation, user roles, capabilities
Requires at least: 6.8
Tested up to:      7.2
Requires PHP:      7.4
Stable tag:        1.2.0
License:           GPLv2 or later
License URI:       https://www.gnu.org/licenses/gpl-2.0.html

Give each editor one language so every translator works only in their own language, with a clean per-language view. Built for Polylang.

== Description ==

LangDesk turns a multilingual Polylang site into a tidy workspace for translation
teams. Assign a language to a user and they can only edit content in that
language, while still being able to read the source language to translate from it.
One translator, one language: that is what keeps a multilingual team tidy.

* **Per-language editing.** A translator can edit only the language assigned to
  them. Other languages stay readable but cannot be changed (fail-closed: enforced
  at the capability level, so it also covers the block editor / REST API, quick
  edit, bulk edit and page builders).
* **A clean working view.** A restricted translator's post lists default to their
  own language, so their content is always front and centre, instead of the
  all-languages mix. A "To translate into X" view lists every post, in any
  language, that has no translation in their language yet (with a count), where
  Polylang's own "+" creates the translation. This view needs Polylang 3.9 or newer.
* **Composes with your roles.** LangDesk only restricts by language. Whether a
  user can publish or only submit for review still follows their WordPress role.
  Site managers (manage_options) are never restricted.

Requires the free [Polylang](https://wordpress.org/plugins/polylang/) plugin.

== Installation ==

1. Install and activate Polylang, and configure your languages.
2. Install LangDesk: Plugins > Add New > Upload, then activate.
3. Edit a user's profile and choose their working language under "LangDesk:
   Translation Languages".

Give translators a non-administrator role such as Editor, Author or Contributor.
LangDesk never restricts site managers (anyone who can manage the whole site, like
an Administrator), so a translator on an Administrator role is not limited by
language.

== Frequently Asked Questions ==

= Does it work with the free Polylang or only Polylang Pro? =

It works with both. With the free Polylang, LangDesk is all you need: no role
editor plugin and no capabilities to type by hand, just tick the languages on the
user's profile.

Polylang Pro 3.8+ has its own per-language capabilities. You do not need to set
those up to use LangDesk. If a user is restricted by both, both restrictions apply
(the stricter one wins), and LangDesk shows a note on that user's profile.

= What happens to a user with no language assigned? =

Nothing changes for them. A user is restricted only once a language is
assigned. Site managers (manage_options) are never restricted.

= Can a translator still see the source content to translate from it? =

Yes. Reading is never blocked; only writing other languages is. A "To translate
into X" view lists the posts that still have no translation in the translator's
language, where Polylang's own "+" creates the translation.

= My translator can still edit every language. Why? =

LangDesk never restricts site managers, that is any user who can manage the whole
site (Administrators and anyone with the manage_options capability). Give the
translator a role such as Editor, Author or Contributor instead of Administrator.

= Are media files restricted by language too? =

Only when Polylang translates media. LangDesk restricts what Polylang translates:
posts, pages, the custom post types and taxonomies you enabled, and media if
"Media" is turned on in Languages > Settings. With that setting off, media files
have no language, so the usual WordPress role rules apply to them (for example,
any Editor can edit or delete any file).

== Screenshots ==

1. Assigning a working language on a user's profile.
2. A translator's post list, filtered to their own language, with the "To translate into X" view.

== Changelog ==

= 1.2.0 =
* New: categories, tags and other translated taxonomies are now protected. A
  translator can no longer edit or delete a term in another language.
* New: a category or tag created by a translator is always created in their own
  language, and the Categories and Tags screens open in their language.
* Changed: Polylang's language choices (post editor, category form, quick edit,
  media) only offer a translator their own language.
* Docs: media files are restricted by language only when media translation is
  turned on in Polylang.

= 1.1.0 =
* Tested with WordPress 7.2 and Polylang 3.9. Now requires WordPress 6.8 or newer.
* Polylang is declared as a required plugin, so WordPress asks for it before
  LangDesk can be activated.
* New: a note on the user profile when Polylang Pro also restricts that user by
  language (both restrictions apply).
* Changed: each translator is now assigned a single working language (a choice
  instead of checkboxes). Users who already have several languages keep working as
  before until you edit their assignment.
* Fix: a translator's post list could come out empty when Polylang's own language
  filter was set to a different language.
* Security hardening (Polylang 3.8+): Polylang itself now refuses languages a
  translator does not own. The "+" link to start a translation and the language
  choices are only offered for the translator's own language, and a post, category
  or media item can no longer be switched to another language.
* Security: pages in another language are now protected on every path (some checks
  for pages were not covered before).
* Security: anything a translator creates, by any route (editor, REST API, quick
  draft, media upload), is created in their own language.
* Improved: the "To translate into X" view now lists posts written in any language
  (not only the default one), shows a count, is available to every translator and
  runs as a single query. It needs Polylang 3.9 or newer.
* Removed the "All in {source}" view: Polylang's own language views in the post
  list now cover it.
* Tidied the plugin description and removed unused code.

= 1.0.1 =
* Documentation only: clarified that the plugin works with both the free Polylang
  and Polylang Pro, and tidied the readme. No functional changes.

= 1.0.0 =
* Initial release: per-language edit restriction, user language assignment,
  to-translate queue.

== Upgrade Notice ==

= 1.2.0 =
Translators can no longer edit or delete categories and tags in other languages, and language choices only offer their own language.

= 1.1.0 =
Each translator now has a single language, with a new "To translate" view and stricter language enforcement. Compatible with WordPress 7.2 and Polylang 3.9; requires WordPress 6.8 or newer.

= 1.0.1 =
Documentation update only; no functional changes.

= 1.0.0 =
Initial release.
