<?php
defined( 'ABSPATH' ) || exit;

/**
 * Translator workspace via NATIVE post lists (not custom screens).
 *
 * Polylang's admin language filter is a single, sticky, per-user setting. So:
 *
 *   - "My content": a restricted translator's native list defaults to their own
 *     language, whatever Polylang's sticky filter is currently set to.
 *   - "To translate into X": a view link listing every post, in any language,
 *     that has no translation in the translator's language yet. It is built on
 *     Polylang's own "untranslated in" list filter (Polylang 3.9+), so the query
 *     is a single SQL statement and the link is hidden on older Polylang.
 *   - An explicit language in the URL (Polylang's own language views) is
 *     respected for that request: reading is never restricted.
 *
 * Creation of the missing translation is left to Polylang's native "+" column.
 */
class LangDesk_Workspace {

	public function register(): void {
		// Late priority so we run after Polylang's own language filtering.
		add_action( 'pre_get_posts', [ $this, 'filter_admin_list' ], 9999 );

		// Polylang filters the list by its own sticky admin language BEFORE
		// pre_get_posts. If that language differs from the one we want (e.g. the
		// translator clicked another language once), both filters would apply and
		// the list would come out empty. So tell Polylang which language this
		// request is about.
		LangDesk_Polylang::override_admin_language( [ $this, 'list_language' ] );

		// A translator's pre-selected language is always their own, not whatever
		// Polylang's sticky filter was last set to.
		LangDesk_Polylang::override_preferred_language( [ $this, 'preferred_language' ] );

		add_action( 'current_screen', [ $this, 'maybe_add_view_links' ] );
	}

	/**
	 * The language a restricted translator's post list should show in THIS
	 * request:
	 *
	 *   - a language slug: show that language;
	 *   - LangDesk_Polylang::ALL_LANGUAGES: show every language;
	 *   - '': LangDesk has no say (not a list screen, unrestricted user,
	 *     untranslated post type, or an explicit Polylang language choice).
	 *
	 * Single source of truth for both the Polylang admin-language override and
	 * our own pre_get_posts filter, so the two can never disagree.
	 *
	 * Avoids get_current_screen() (not available this early); reads the request
	 * and the global pagenow instead.
	 */
	public function list_language(): string {
		if ( ! is_admin() ) {
			return '';
		}

		$pagenow = $GLOBALS['pagenow'] ?? '';
		if ( 'edit-tags.php' === $pagenow ) {
			return $this->term_list_language();
		}
		if ( 'edit.php' !== $pagenow ) {
			return '';
		}

		// An explicit language in the URL (Polylang's own language views and
		// filter) is a deliberate choice to look at another language. Reading is
		// never restricted, so we step aside for that request.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list view switch, no state change.
		if ( isset( $_GET['lang'] ) ) {
			return '';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only.
		$post_type = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : 'post';
		if ( ! LangDesk_Polylang::is_translated_post_type( $post_type ) ) {
			return '';
		}

		$user_id = get_current_user_id();
		if ( ! LangDesk_Assignment::is_restricted( $user_id ) ) {
			return '';
		}

		// "Untranslated in X" (our "To translate" link, or Polylang's dropdown):
		// the posts to translate can be written in any language, so the list must
		// not be narrowed to one.
		if ( '' !== $this->untranslated_target() ) {
			return LangDesk_Polylang::ALL_LANGUAGES;
		}

		// Default "my content" view: the translator's own language. Users who
		// still hold several languages from before 1.1.0 are left unfiltered.
		$langs = LangDesk_Assignment::get_user_languages( $user_id );
		return 1 === count( $langs ) ? $langs[0] : '';
	}

	/** A restricted translator's own language, or '' for everyone else. */
	public function preferred_language(): string {
		$user_id = get_current_user_id();
		if ( ! LangDesk_Assignment::is_restricted( $user_id ) ) {
			return '';
		}
		$langs = LangDesk_Assignment::get_user_languages( $user_id );
		return (string) reset( $langs );
	}

	/**
	 * Same idea for the category / tag list: default it to the translator's own
	 * language, so the terms they can edit (and the "add new" form) are in their
	 * language whatever Polylang's sticky filter says.
	 */
	private function term_list_language(): string {
		// Explicit language choice, or Polylang is already told which language the
		// request is about (editing a term, or creating a term translation).
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list view switch, no state change.
		if ( isset( $_GET['lang'] ) || isset( $_GET['tag_ID'] ) || isset( $_GET['new_lang'] ) ) {
			return '';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only.
		$taxonomy = isset( $_GET['taxonomy'] ) ? sanitize_key( wp_unslash( $_GET['taxonomy'] ) ) : 'post_tag';
		if ( ! LangDesk_Polylang::is_translated_taxonomy( $taxonomy ) ) {
			return '';
		}

		$user_id = get_current_user_id();
		if ( ! LangDesk_Assignment::is_restricted( $user_id ) ) {
			return '';
		}

		$langs = LangDesk_Assignment::get_user_languages( $user_id );
		return 1 === count( $langs ) ? $langs[0] : '';
	}

	/** Language slug of the "untranslated in" filter in this request, or ''. */
	private function untranslated_target(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list view switch, no state change.
		if ( empty( $_GET[ LangDesk_Polylang::UNTRANSLATED_ARG ] ) ) {
			return '';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only.
		return sanitize_key( wp_unslash( $_GET[ LangDesk_Polylang::UNTRANSLATED_ARG ] ) );
	}

	/** Pin the main admin list query to the translator's own language. */
	public function filter_admin_list( WP_Query $query ): void {
		if ( ! $query->is_main_query() ) {
			return;
		}

		$lang = $this->list_language();
		if ( '' === $lang || LangDesk_Polylang::ALL_LANGUAGES === $lang ) {
			return;
		}

		$query->set( 'lang', $lang );
	}

	/**
	 * Add the "To translate into X" link to the views row of a translated post
	 * type's list, for restricted translators.
	 */
	public function maybe_add_view_links( WP_Screen $screen ): void {
		if ( 'edit' !== $screen->base ) {
			return;
		}
		if ( ! LangDesk_Polylang::supports_untranslated_filter() ) {
			return;
		}
		if ( ! LangDesk_Polylang::is_translated_post_type( (string) $screen->post_type ) ) {
			return;
		}
		if ( ! LangDesk_Assignment::is_restricted( get_current_user_id() ) ) {
			return;
		}
		// After Polylang has added its own language views (default priority).
		add_filter( "views_{$screen->id}", [ $this, 'add_view_links' ], 20 );

		// In the "to translate" view the target language's column carries the "+"
		// that starts the translation. Polylang hides the column of its sticky
		// filter language, which is often that very language: bring it back.
		if ( '' !== $this->untranslated_target() ) {
			add_filter( 'hidden_columns', [ $this, 'show_target_column' ], 20 );
		}
	}

	/**
	 * @param string[] $hidden
	 * @return string[]
	 */
	public function show_target_column( $hidden ) {
		if ( ! is_array( $hidden ) ) {
			return $hidden;
		}
		$column = LangDesk_Polylang::language_column_id( $this->untranslated_target() );
		return array_values( array_diff( $hidden, [ $column ] ) );
	}

	/**
	 * Drop the "untranslated in" filter from another view's link.
	 *
	 * Polylang builds its language views from the current URL, so from inside the
	 * "to translate" view they would carry the filter along: "English" would mean
	 * "English posts not translated into English", i.e. an empty list.
	 */
	private function without_untranslated_filter( string $view_html ): string {
		return (string) preg_replace_callback(
			'/href=(["\'])(.*?)\1/',
			static function ( array $m ): string {
				$url = remove_query_arg( LangDesk_Polylang::UNTRANSLATED_ARG, wp_specialchars_decode( $m[2] ) );
				return 'href=' . $m[1] . esc_url( $url ) . $m[1];
			},
			$view_html
		);
	}

	/**
	 * @param array<string,string> $views
	 * @return array<string,string>
	 */
	public function add_view_links( $views ) {
		$screen = get_current_screen();
		if ( ! $screen || ! is_array( $views ) ) {
			return $views;
		}

		$active = $this->untranslated_target();

		if ( '' !== $active ) {
			foreach ( $views as $key => $html ) {
				if ( is_string( $html ) ) {
					$views[ $key ] = $this->without_untranslated_filter( $html );
				}
			}
		}

		foreach ( LangDesk_Assignment::get_user_languages( get_current_user_id() ) as $lang ) {
			$url = add_query_arg(
				[
					'post_type'                         => $screen->post_type,
					LangDesk_Polylang::UNTRANSLATED_ARG => $lang,
				],
				admin_url( 'edit.php' )
			);

			$label = sprintf(
				/* translators: %s is a language name. */
				esc_html__( 'To translate into %s', 'langdesk-for-polylang' ),
				esc_html( LangDesk_Polylang::language_name( $lang ) )
			);

			$count = LangDesk_Polylang::count_untranslated( $lang, (string) $screen->post_type );
			$class = ( $active === $lang ) ? ' class="current" aria-current="page"' : '';

			$views[ 'langdesk_' . $lang ] = sprintf(
				'<a href="%s"%s>%s <span class="count">(%s)</span></a>',
				esc_url( $url ),
				$class,
				$label,
				esc_html( number_format_i18n( $count ) )
			);
		}

		return $views;
	}
}
