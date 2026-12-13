<?php
defined( 'ABSPATH' ) || exit;

use WP_Syntex\Polylang\Capabilities\Capabilities;
use WP_Syntex\Polylang\Model\Languages_Proxy_Interface;

/**
 * Part of the Polylang bridge. Loaded ONLY by
 * LangDesk_Polylang::register_language_filter(), after it has verified that
 * Polylang's language-proxy interface exists and still has the shape this file
 * was written against. Never require it from anywhere else.
 *
 * Polylang builds the language choices it offers a user (the language box in
 * the editor, the "add category" form, quick edit, media) from its "translator"
 * language list. In the free Polylang that list is every language, so a
 * translator could pick a language they do not own and only then be refused.
 * This narrows the list to the languages the user may actually translate into,
 * as decided by Polylang's capability user (LangDesk's assignment, plus
 * Polylang Pro's own rules when present).
 */
final class LangDesk_Polylang_Translator_Languages implements Languages_Proxy_Interface {

	public function key(): string {
		return 'translator';
	}

	public function filter( array $languages ): array {
		$user = Capabilities::get_user();

		return array_filter(
			$languages,
			static function ( $language ) use ( $user ) {
				return $language instanceof PLL_Language && $user->can_translate( $language );
			}
		);
	}
}
