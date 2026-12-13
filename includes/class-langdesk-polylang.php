<?php
defined( 'ABSPATH' ) || exit;

/**
 * The single point of contact with Polylang.
 *
 * INVARIANT: every pll_* call in this plugin goes through here. If Polylang ever
 * changes its public API, this is the only file that needs touching. No other
 * class may call pll_* directly.
 *
 * Each method is defensive (function_exists guard) so a partially-loaded or
 * deactivated Polylang degrades to a safe empty/null result instead of fataling.
 */
final class LangDesk_Polylang {

	/** Polylang's public query var for its "untranslated in {lang}" list filter. */
	public const UNTRANSLATED_ARG = 'untranslated_in';

	/** Resolver result meaning "show every language" (see override_admin_language). */
	public const ALL_LANGUAGES = 'all';

	/** Is Polylang available and far enough booted to answer language queries? */
	public static function is_active(): bool {
		return function_exists( 'pll_languages_list' ) && function_exists( 'pll_get_post_language' );
	}

	/**
	 * All language slugs configured in Polylang.
	 *
	 * @return string[] e.g. [ 'tr', 'en' ]
	 */
	public static function languages(): array {
		if ( ! function_exists( 'pll_languages_list' ) ) {
			return [];
		}
		$langs = pll_languages_list( [ 'fields' => 'slug' ] );
		return is_array( $langs ) ? array_values( array_map( 'strval', $langs ) ) : [];
	}

	/** Human-readable name for a language slug (for UI labels). */
	public static function language_name( string $slug ): string {
		if ( ! function_exists( 'pll_languages_list' ) ) {
			return $slug;
		}
		$slugs = pll_languages_list( [ 'fields' => 'slug' ] );
		$names = pll_languages_list( [ 'fields' => 'name' ] );
		if ( is_array( $slugs ) && is_array( $names ) ) {
			$idx = array_search( $slug, $slugs, true );
			if ( false !== $idx && isset( $names[ $idx ] ) ) {
				return (string) $names[ $idx ];
			}
		}
		return $slug;
	}

	/**
	 * Language slug of a post, or '' when it has none / cannot be determined.
	 *
	 * Returning '' is meaningful: the Guard treats "unknown language" as a
	 * fail-closed signal, never as "allowed".
	 */
	public static function post_language( int $post_id ): string {
		if ( ! function_exists( 'pll_get_post_language' ) ) {
			return '';
		}
		$lang = pll_get_post_language( $post_id, 'slug' );
		return is_string( $lang ) ? $lang : '';
	}

	/** Is this post type managed (translatable) by Polylang? */
	public static function is_translated_post_type( string $post_type ): bool {
		if ( function_exists( 'pll_is_translated_post_type' ) ) {
			return (bool) pll_is_translated_post_type( $post_type );
		}
		return false;
	}

	/**
	 * Shape of Polylang's capability interfaces this plugin was written against
	 * (Polylang 3.8 – 3.9). See integrate_capabilities().
	 */
	private const USER_INTERFACE_SHAPE = 'can_translate(PLL_Language $language):bool|can_translate_all(array $languages):bool|can_translate_or_die(PLL_Language $language):void|get_id():int|get_preferred_language_slug():string|has_cap($capability,...$args):bool|is_translator():bool';

	private const CREATOR_INTERFACE_SHAPE = 'get(WP_User $user):WP_Syntex\\Polylang\\Capabilities\\User\\User_Interface';

	private const PROXY_INTERFACE_SHAPE = 'filter(array $languages):array|key():string';

	/**
	 * Make Polylang itself enforce the LangDesk assignment (Polylang 3.8+).
	 *
	 * Polylang routes every "may this user use language X?" decision through a
	 * replaceable user object. Plugging ours in makes Polylang hide the "+" links
	 * and language choices a translator does not own and refuse to assign such a
	 * language to a post, term or media item.
	 *
	 * This is NOT part of Polylang's public pll_* API, so it is strictly
	 * best-effort: if the interfaces are missing or their shape has changed, we do
	 * nothing and the map_meta_cap guard keeps working on its own. Must run before
	 * Polylang boots (plugins_loaded @1), because Polylang captures the user
	 * object when it builds its admin.
	 *
	 * @return bool Whether the integration is active.
	 */
	public static function integrate_capabilities(): bool {
		$user_interface    = 'WP_Syntex\\Polylang\\Capabilities\\User\\User_Interface';
		$creator_interface = 'WP_Syntex\\Polylang\\Capabilities\\User\\Creator_Interface';
		$default_creator   = 'WP_Syntex\\Polylang\\Capabilities\\User\\Creator';
		$capabilities      = 'WP_Syntex\\Polylang\\Capabilities\\Capabilities';

		try {
			if ( ! interface_exists( $user_interface ) || ! interface_exists( $creator_interface )
				|| ! class_exists( $default_creator ) || ! class_exists( $capabilities )
				|| ! is_callable( [ $capabilities, 'set_user_creator' ] ) ) {
				return false;
			}
			if ( self::USER_INTERFACE_SHAPE !== self::interface_shape( $user_interface )
				|| self::CREATOR_INTERFACE_SHAPE !== self::interface_shape( $creator_interface ) ) {
				return false;
			}

			// Keep whatever is already in place (e.g. Polylang Pro) and wrap it.
			$inner    = null;
			$property = new ReflectionProperty( $capabilities, 'creator' );
			$property->setAccessible( true );
			$current = $property->getValue();
			if ( $current instanceof $creator_interface ) {
				$inner = $current;
			}
			if ( null === $inner ) {
				$inner = new $default_creator();
			}

			require_once LANGDESK_DIR . 'includes/class-langdesk-polylang-user.php';
			$capabilities::set_user_creator( new LangDesk_Polylang_User_Creator( $inner ) );

			// Once Polylang's model exists, also narrow the language choices it
			// offers (see register_language_filter).
			add_action( 'pll_init', [ self::class, 'register_language_filter' ] );
			return true;
		} catch ( Throwable $e ) {
			return false;
		}
	}

	/**
	 * Narrow the languages Polylang offers a user (language boxes, "add category"
	 * form, quick edit, media) to those they may translate into. Without this a
	 * translator can pick a foreign language and is only refused on save.
	 *
	 * Same best-effort contract as integrate_capabilities(): internal Polylang
	 * API, used only if present and unchanged; otherwise nothing happens and
	 * the refusal on save still protects the content.
	 *
	 * @param object $polylang Polylang's main object, passed by the pll_init action.
	 */
	public static function register_language_filter( $polylang ): void {
		$proxy_interface = 'WP_Syntex\\Polylang\\Model\\Languages_Proxy_Interface';

		try {
			if ( ! interface_exists( $proxy_interface )
				|| self::PROXY_INTERFACE_SHAPE !== self::interface_shape( $proxy_interface ) ) {
				return;
			}
			if ( ! is_object( $polylang ) || ! isset( $polylang->model->languages )
				|| ! is_callable( [ $polylang->model->languages, 'register_proxy' ] ) ) {
				return;
			}

			require_once LANGDESK_DIR . 'includes/class-langdesk-polylang-languages.php';
			$polylang->model->languages->register_proxy( new LangDesk_Polylang_Translator_Languages() );
		} catch ( Throwable $e ) {
			return;
		}
	}

	/** Stable description of an interface's methods, to detect API changes. */
	private static function interface_shape( string $interface ): string {
		$methods = [];
		foreach ( ( new ReflectionClass( $interface ) )->getMethods() as $method ) {
			$params = [];
			foreach ( $method->getParameters() as $param ) {
				$params[] = ( $param->hasType() ? (string) $param->getType() . ' ' : '' )
					. ( $param->isVariadic() ? '...' : '' ) . '$' . $param->getName();
			}
			$methods[] = $method->getName() . '(' . implode( ',', $params ) . '):'
				. ( $method->hasReturnType() ? (string) $method->getReturnType() : '' );
		}
		sort( $methods );
		return implode( '|', $methods );
	}

	/** List-table column id Polylang uses for a language (holds the "+" / edit icon). */
	public static function language_column_id( string $slug ): string {
		return 'language_' . $slug;
	}

	/**
	 * Does this Polylang offer the "untranslated in" list filter (3.9+)?
	 * The "To translate" view is built on it and is hidden without it.
	 */
	public static function supports_untranslated_filter(): bool {
		return defined( 'POLYLANG_VERSION' ) && version_compare( POLYLANG_VERSION, '3.9', '>=' );
	}

	/**
	 * Number of posts of a type, in any language, that have no translation in
	 * $lang yet. One SQL query, run by Polylang's own "untranslated in" filter.
	 */
	public static function count_untranslated( string $lang, string $post_type ): int {
		if ( '' === $lang || '' === $post_type || ! self::supports_untranslated_filter() ) {
			return 0;
		}
		$query = new WP_Query(
			[
				'post_type'            => $post_type,
				'post_status'          => [ 'publish', 'draft', 'pending', 'future', 'private' ],
				'posts_per_page'       => 1,
				'fields'               => 'ids',
				'lang'                 => '', // Every language, not the admin filter's.
				self::UNTRANSLATED_ARG => $lang,
			]
		);
		return (int) $query->found_posts;
	}

	/**
	 * Language slugs a user may translate according to Polylang Pro's own
	 * per-language capabilities (`translate_{slug}`, Polylang Pro 3.8+).
	 *
	 * Informational only: LangDesk never relaxes its own guard because of these.
	 * An empty result means Polylang Pro is not restricting this user by language.
	 *
	 * @return string[]
	 */
	public static function pro_language_caps( WP_User $user ): array {
		if ( ! defined( 'POLYLANG_PRO' ) ) {
			return [];
		}
		$slugs = [];
		foreach ( self::languages() as $slug ) {
			if ( ! empty( $user->allcaps[ 'translate_' . $slug ] ) ) {
				$slugs[] = $slug;
			}
		}
		return $slugs;
	}

	/**
	 * Let a callback decide Polylang's admin "current language" for a request.
	 *
	 * Polylang filters admin lists by this language (its sticky per-user filter
	 * by default). The resolver returns a language slug to use instead,
	 * self::ALL_LANGUAGES for no language filter at all, or '' to leave
	 * Polylang's own choice alone. Uses Polylang's documented
	 * `pll_admin_current_language` filter (Polylang 3.2+).
	 *
	 * @param callable():string $resolver
	 */
	public static function override_admin_language( callable $resolver ): void {
		add_filter(
			'pll_admin_current_language',
			static function ( $curlang, $polylang ) use ( $resolver ) {
				$slug = (string) $resolver();
				if ( self::ALL_LANGUAGES === $slug ) {
					return false; // Polylang's own value for "Show all languages".
				}
				// is_callable(), not method_exists(): Polylang's model serves
				// get_language() through __call since its 3.8 refactor.
				if ( '' === $slug || ! is_object( $polylang ) || ! isset( $polylang->model ) || ! is_callable( [ $polylang->model, 'get_language' ] ) ) {
					return $curlang;
				}
				$language = $polylang->model->get_language( $slug );
				return $language ? $language : $curlang;
			},
			10,
			2
		);
	}

	/**
	 * Let a callback decide Polylang's admin "preferred language": the language
	 * Polylang pre-selects in its language boxes and gives to new content. The
	 * resolver returns a language slug, or '' to leave Polylang's choice alone.
	 * Uses Polylang's documented `pll_admin_preferred_language` filter.
	 *
	 * REQUIRED alongside register_language_filter(): Polylang's dropdown assumes
	 * its pre-selected language is among the offered ones and fatals otherwise.
	 *
	 * @param callable():string $resolver
	 */
	public static function override_preferred_language( callable $resolver ): void {
		add_filter(
			'pll_admin_preferred_language',
			static function ( $pref_lang ) use ( $resolver ) {
				$slug = (string) $resolver();
				if ( '' === $slug || ! function_exists( 'pll_languages_list' ) ) {
					return $pref_lang;
				}
				$languages = pll_languages_list( [ 'fields' => '' ] );
				foreach ( is_array( $languages ) ? $languages : [] as $language ) {
					if ( is_object( $language ) && isset( $language->slug ) && $slug === $language->slug ) {
						return $language;
					}
				}
				return $pref_lang;
			}
		);
	}

	/** Is this taxonomy managed (translatable) by Polylang? */
	public static function is_translated_taxonomy( string $taxonomy ): bool {
		return function_exists( 'pll_is_translated_taxonomy' ) && (bool) pll_is_translated_taxonomy( $taxonomy );
	}

	/** Language slug of a term, or '' when it has none / cannot be determined. */
	public static function term_language( int $term_id ): string {
		if ( ! function_exists( 'pll_get_term_language' ) ) {
			return '';
		}
		$lang = pll_get_term_language( $term_id, 'slug' );
		return is_string( $lang ) ? $lang : '';
	}

	/** Assign a language to a term. */
	public static function set_term_language( int $term_id, string $lang ): void {
		if ( function_exists( 'pll_set_term_language' ) ) {
			pll_set_term_language( $term_id, $lang );
		}
	}

	/** Assign a language to a post. */
	public static function set_post_language( int $post_id, string $lang ): void {
		if ( function_exists( 'pll_set_post_language' ) ) {
			pll_set_post_language( $post_id, $lang );
		}
	}
}
