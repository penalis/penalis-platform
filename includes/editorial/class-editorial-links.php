<?php
/**
 * External link attributes for writer submissions.
 *
 * @package Penalis_Platform
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Updates external anchors in article HTML.
 */
final class Penalis_Editorial_Links {
	/**
	 * Normalize outbound links while leaving the rest of the article intact.
	 *
	 * @param string $content Article HTML.
	 * @return string
	 */
	public static function normalize( $content ) {
		if ( false === stripos( $content, '<a' ) ) {
			return $content;
		}

		$site_host = strtolower( rtrim( (string) wp_parse_url( home_url(), PHP_URL_HOST ), '.' ) );
		if ( '' === $site_host ) {
			return $content;
		}

		if ( ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
			return self::normalize_legacy_html( $content, $site_host );
		}

		$processor = new WP_HTML_Tag_Processor( $content );
		while ( $processor->next_tag( 'A' ) ) {
			if ( ! self::is_external( $processor->get_attribute( 'href' ), $site_host ) ) {
				continue;
			}

			$existing_rel = $processor->get_attribute( 'rel' );
			$rel          = self::normalize_rel( is_string( $existing_rel ) ? $existing_rel : '' );
			if ( '_blank' !== $processor->get_attribute( 'target' ) ) {
				$processor->set_attribute( 'target', '_blank' );
			}
			if ( $rel !== $existing_rel ) {
				$processor->set_attribute( 'rel', $rel );
			}
		}

		return $processor->get_updated_html();
	}

	/**
	 * Whether a link uses HTTP(S) and points to a different host.
	 *
	 * @param mixed  $href      Decoded link URL.
	 * @param string $site_host Lowercase site host.
	 * @return bool
	 */
	private static function is_external( $href, $site_host ) {
		if ( ! is_string( $href ) || ! preg_match( '~^(?:https?:)?//~i', trim( $href ) ) ) {
			return false;
		}

		$host = strtolower( rtrim( (string) wp_parse_url( trim( $href ), PHP_URL_HOST ), '.' ) );
		return '' !== $host && $site_host !== $host;
	}

	/**
	 * Merge the required link relationships with any author-supplied tokens.
	 *
	 * @param string $rel Existing decoded relationship attribute.
	 * @return string
	 */
	private static function normalize_rel( $rel ) {
		$values = array(
			'ugc'      => 'ugc',
			'nofollow' => 'nofollow',
			'noopener' => 'noopener',
		);

		foreach ( preg_split( '/[\s,]+/', $rel, -1, PREG_SPLIT_NO_EMPTY ) as $value ) {
			$key = strtolower( $value );
			if ( 'opener' !== $key ) {
				$values[ $key ] ??= $value;
			}
		}

		return implode( ' ', $values );
	}

	/**
	 * Update anchors on WordPress 6.0 and 6.1 without serializing the document.
	 *
	 * @param string $content   Article HTML.
	 * @param string $site_host Lowercase site host.
	 * @return string
	 */
	private static function normalize_legacy_html( $content, $site_host ) {
		// Match whole tags so quoted markup, comments and raw text are not read as links.
		$tags       = <<<'REGEX'
~<!--.*?(?:-->|$)
| <(?P<raw>script|style|textarea|title|xmp|iframe|noembed|noframes|noscript)(?=[\s/>])
  (?:"[^"]*"|'[^']*'|[^"'>])*+>.*?(?:</\k<raw>\s*>|$)
| <(?P<tag>/?[a-z][a-z0-9:-]*)(?=[\s/>])(?P<attrs>(?:"[^"]*"|'[^']*'|[^"'>])*+)>
~isx
REGEX;
		$attributes = <<<'REGEX'
~\s+([^\s"'<>=/]+)(?:\s*=\s*("[^"]*"|'[^']*'|[^\s"'=<>]+))?|/\s*$~
REGEX;

		return preg_replace_callback(
			$tags,
			static function ( $tag ) use ( $site_host, $attributes ) {
				if ( 0 !== strcasecmp( $tag['tag'] ?? '', 'a' ) ) {
					return $tag[0];
				}

				$values = array();
				$attrs  = preg_replace_callback(
					$attributes,
					static function ( $attr ) use ( &$values ) {
						$name = strtolower( $attr[1] ?? '' );
						if ( 'href' === $name || 'rel' === $name ) {
							$value = $attr[2] ?? '';
							if ( '"' === ( $value[0] ?? '' ) || "'" === ( $value[0] ?? '' ) ) {
								$value = substr( $value, 1, -1 );
							}
							$values[ $name ] ??= html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
						}

						return '' === $name || 'rel' === $name || 'target' === $name ? '' : $attr[0];
					},
					$tag['attrs']
				);

				if ( null === $attrs || ! self::is_external( $values['href'] ?? null, $site_host ) ) {
					return $tag[0];
				}

				return '<' . $tag['tag'] . rtrim( $attrs ) . ' target="_blank" rel="' . esc_attr( self::normalize_rel( $values['rel'] ?? '' ) ) . '">';
			},
			$content
		) ?? $content;
	}
}
