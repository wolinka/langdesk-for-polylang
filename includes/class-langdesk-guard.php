<?php
defined( 'ABSPATH' ) || exit;

/**
 * Permission guard. The security core of the plugin.
 *
 * INVARIANT (fail-closed): a restricted user may only write a post whose
 * language is in their allowed set. If the language cannot be determined on a
 * translated post type, access is DENIED, never granted.
 *
 * INVARIANT (map_meta_cap level): enforcement happens on the capability map, not
 * by hiding the edit screen. This makes it cover every write path at once,
 * including the REST API (block editor), quick/bulk edit and page builders such
 * as Elementor, all of which ultimately check `current_user_can('edit_post')`.
 *
 * Reading is never restricted (okuma != yazma): a translator must be able to
 * open the source-language post to translate from it.
 *
 * NEW POSTS: "Add New" creates an empty auto-draft, which Polylang assigns the
 * default language. The guard must not block that (it would show "you attempted
 * to edit an item that doesn't exist"), so auto-drafts are allowed through and
 * their language is pinned to the translator's own language on creation
 * (lock_new_post_language, which covers every creation path), after which
 * normal enforcement applies.
 */
class LangDesk_Guard {

	/**
	 * Meta capabilities that carry a target post ID we must vet.
	 *
	 * The *_page names are not aliases we can ignore: WordPress passes the name it
	 * was asked about to this filter, and core (XML-RPC, the delete-page AJAX
	 * action) and Polylang (via the page type's cap->edit_post) ask for
	 * 'edit_page' / 'delete_page' directly. Custom post types with their own
	 * capability names need no entry: core re-maps those through 'edit_post' etc.
	 */
	private const GUARDED_CAPS = [ 'edit_post', 'delete_post', 'publish_post', 'edit_page', 'delete_page' ];

	/**
	 * Term meta capabilities (categories, tags, translated custom taxonomies).
	 * 'assign_term' is deliberately absent: attaching terms to a post is governed
	 * by the post guard, and Polylang keeps a post's terms in the post's language.
	 */
	private const GUARDED_TERM_CAPS = [ 'edit_term', 'delete_term' ];

	public function register(): void {
		add_filter( 'map_meta_cap', [ $this, 'map_meta_cap' ], 10, 4 );
		add_action( 'wp_insert_post', [ $this, 'lock_new_post_language' ], 10, 3 );
		// 'created_term' fires after 'create_term', where Polylang assigns the
		// new term's language (priorities 900/999), so this wins.
		add_action( 'created_term', [ $this, 'lock_new_term_language' ], 10, 3 );
	}

	/**
	 * @param string[] $caps    Primitive caps WordPress will require.
	 * @param string   $cap     The meta capability being checked.
	 * @param int      $user_id User being checked.
	 * @param array    $args    $args[0] is the post ID for post meta caps.
	 * @return string[]
	 */
	public function map_meta_cap( array $caps, string $cap, int $user_id, array $args ): array {
		if ( in_array( $cap, self::GUARDED_TERM_CAPS, true ) ) {
			return $this->map_term_cap( $caps, $user_id, $args );
		}
		if ( ! in_array( $cap, self::GUARDED_CAPS, true ) || empty( $args[0] ) ) {
			return $caps;
		}
		if ( ! LangDesk_Assignment::is_restricted( $user_id ) ) {
			return $caps;
		}

		$post_id   = (int) $args[0];
		$post_type = get_post_type( $post_id );

		// LangDesk only governs post types Polylang actually translates.
		if ( ! $post_type || ! LangDesk_Polylang::is_translated_post_type( $post_type ) ) {
			return $caps;
		}

		// A brand-new empty post: let the editor open. Its language is pinned to
		// the translator's own language in lock_new_post_language(), so normal
		// enforcement kicks in as soon as it becomes a real draft.
		if ( 'auto-draft' === get_post_status( $post_id ) ) {
			return $caps;
		}

		$allowed   = LangDesk_Assignment::get_user_languages( $user_id );
		$post_lang = LangDesk_Polylang::post_language( $post_id );

		// Fail-closed: unknown language, or a language outside the user's set,
		// means no write. '' (no language) on a translated type is a deny.
		if ( '' === $post_lang || ! in_array( $post_lang, $allowed, true ) ) {
			return [ 'do_not_allow' ];
		}

		return $caps;
	}

	/**
	 * Same rule for terms: a restricted translator may only edit or delete a
	 * category / tag / translated custom-taxonomy term in their own language.
	 * Fail-closed on an unknown term language, like posts.
	 *
	 * @param string[] $caps
	 * @param array    $args $args[0] is the term ID.
	 * @return string[]
	 */
	private function map_term_cap( array $caps, int $user_id, array $args ): array {
		if ( empty( $args[0] ) || ! LangDesk_Assignment::is_restricted( $user_id ) ) {
			return $caps;
		}

		$term = get_term( (int) $args[0] );
		// Missing term: core already denies; nothing for us to decide.
		if ( ! $term instanceof WP_Term ) {
			return $caps;
		}
		if ( ! LangDesk_Polylang::is_translated_taxonomy( (string) $term->taxonomy ) ) {
			return $caps;
		}

		$term_lang = LangDesk_Polylang::term_language( (int) $term->term_id );
		if ( '' === $term_lang || ! in_array( $term_lang, LangDesk_Assignment::get_user_languages( $user_id ), true ) ) {
			return [ 'do_not_allow' ];
		}

		return $caps;
	}

	/**
	 * Pin a term a restricted translator newly creates to their own language,
	 * whatever route created it (admin form, quick add in the editor, REST).
	 *
	 * @param int    $term_id  New term ID.
	 * @param int    $tt_id    Term taxonomy ID (unused).
	 * @param string $taxonomy Taxonomy slug.
	 */
	public function lock_new_term_language( $term_id, $tt_id, $taxonomy ): void {
		if ( ! LangDesk_Polylang::is_translated_taxonomy( (string) $taxonomy ) ) {
			return;
		}

		$user_id = get_current_user_id();
		if ( ! LangDesk_Assignment::is_restricted( $user_id ) ) {
			return;
		}

		$allowed = LangDesk_Assignment::get_user_languages( $user_id );
		if ( empty( $allowed ) ) {
			return;
		}
		if ( in_array( LangDesk_Polylang::term_language( (int) $term_id ), $allowed, true ) ) {
			return;
		}

		LangDesk_Polylang::set_term_language( (int) $term_id, $allowed[0] );
	}

	/**
	 * Pin anything a restricted translator newly creates to their own language.
	 *
	 * Runs on wp_insert_post (which fires after Polylang's save_post language
	 * assignment, so this wins) for EVERY creation path, not just the editor:
	 * the REST API, XML-RPC, quick draft and media uploads all end up here, and
	 * on some of them Polylang would use the default language or a language
	 * named in the request. Only touches a new item whose language is not one
	 * the translator may write.
	 *
	 * @param int     $post_id Inserted post ID.
	 * @param WP_Post $post    Inserted post object.
	 * @param bool    $update  Whether this was an update (vs. a new insert).
	 */
	public function lock_new_post_language( int $post_id, WP_Post $post, bool $update ): void {
		if ( $update ) {
			return;
		}
		if ( ! LangDesk_Polylang::is_translated_post_type( (string) $post->post_type ) ) {
			return;
		}

		$user_id = get_current_user_id();
		if ( ! LangDesk_Assignment::is_restricted( $user_id ) ) {
			return;
		}

		$allowed = LangDesk_Assignment::get_user_languages( $user_id );
		if ( empty( $allowed ) ) {
			return;
		}

		// Already a language the translator may write: leave it.
		if ( in_array( LangDesk_Polylang::post_language( $post_id ), $allowed, true ) ) {
			return;
		}

		LangDesk_Polylang::set_post_language( $post_id, $allowed[0] );
	}
}
