<?php
defined( 'ABSPATH' ) || exit;

use WP_Syntex\Polylang\Capabilities\User\Creator_Interface;
use WP_Syntex\Polylang\Capabilities\User\User_Interface;

/**
 * Part of the Polylang bridge. Loaded ONLY by
 * LangDesk_Polylang::integrate_capabilities(), after it has verified that
 * Polylang's capability interfaces exist and still have the exact shape this
 * file was written against (Polylang 3.8+). Never require it from anywhere else:
 * a changed interface would be a fatal error at class declaration.
 *
 * Polylang asks this object "may the current user translate into language X?"
 * before it shows a "+" (new translation) link, lists a language in its language
 * boxes, or assigns a language to a post, term or media item. Answering with the
 * LangDesk assignment makes Polylang itself refuse languages the translator does
 * not own, on top of LangDesk's own map_meta_cap guard.
 *
 * It decorates whatever user object was in place before (Polylang's default, or
 * Polylang Pro's per-language capabilities), so both restrictions apply and the
 * stricter one wins.
 */
final class LangDesk_Polylang_User implements User_Interface {

	private WP_User $user;

	private User_Interface $inner;

	public function __construct( WP_User $user, User_Interface $inner ) {
		$this->user  = $user;
		$this->inner = $inner;
	}

	public function get_id(): int {
		return (int) $this->user->ID;
	}

	public function is_translator(): bool {
		return $this->inner->is_translator() || LangDesk_Assignment::is_restricted( $this->get_id() );
	}

	public function can_translate( PLL_Language $language ): bool {
		return $this->allows( (string) $language->slug ) && $this->inner->can_translate( $language );
	}

	public function can_translate_all( array $languages ): bool {
		foreach ( $languages as $slug ) {
			if ( ! $this->allows( (string) $slug ) ) {
				return false;
			}
		}
		return $this->inner->can_translate_all( $languages );
	}

	public function has_cap( $capability, ...$args ): bool {
		return $this->inner->has_cap( $capability, ...$args );
	}

	public function get_preferred_language_slug(): string {
		if ( LangDesk_Assignment::is_restricted( $this->get_id() ) ) {
			$allowed = LangDesk_Assignment::get_user_languages( $this->get_id() );
			return (string) reset( $allowed );
		}
		return $this->inner->get_preferred_language_slug();
	}

	public function can_translate_or_die( PLL_Language $language ): void {
		if ( ! $this->allows( (string) $language->slug ) ) {
			wp_die(
				esc_html__( 'You are not allowed to create or edit content in this language.', 'langdesk-for-polylang' ),
				'',
				[ 'response' => 403 ]
			);
		}
		$this->inner->can_translate_or_die( $language );
	}

	/** LangDesk's own answer: unrestricted users may use any language. */
	private function allows( string $slug ): bool {
		$user_id = $this->get_id();
		if ( ! LangDesk_Assignment::is_restricted( $user_id ) ) {
			return true;
		}
		return in_array( $slug, LangDesk_Assignment::get_user_languages( $user_id ), true );
	}
}

/**
 * Hands Polylang a LangDesk_Polylang_User for every user it checks, wrapping the
 * object the previous creator would have produced.
 */
final class LangDesk_Polylang_User_Creator implements Creator_Interface {

	private Creator_Interface $inner;

	/** @var array<int,LangDesk_Polylang_User> */
	private array $cache = [];

	public function __construct( Creator_Interface $inner ) {
		$this->inner = $inner;
	}

	public function get( WP_User $user ): User_Interface {
		$id = (int) $user->ID;
		if ( ! isset( $this->cache[ $id ] ) ) {
			$this->cache[ $id ] = new LangDesk_Polylang_User( $user, $this->inner->get( $user ) );
		}
		return $this->cache[ $id ];
	}
}
