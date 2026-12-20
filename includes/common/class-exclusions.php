<?php // phpcs:ignore
/**
 * Rules for shoppers who must not be tracked.
 *
 * @package ACRWC
 * @since 1.2.0
 */

namespace ACRWC\Includes\Common;

defined( 'ABSPATH' ) || exit;

/**
 * Exclusions class.
 *
 * Matches an email address against a list written one rule per line:
 * a full address (jane@example.com) or a domain (example.com or @example.com).
 */
class Exclusions {

	/**
	 * Turn the saved text into a clean list of lowercase rules.
	 *
	 * @since 1.2.0
	 * @param string $text One rule per line. Commas also separate rules.
	 * @return string[]
	 */
	public static function parse( $text ) {
		$rules = preg_split( '/[\r\n,]+/', strtolower( (string) $text ) );
		$rules = array_map( 'trim', is_array( $rules ) ? $rules : array() );

		return array_values( array_unique( array_filter( $rules, 'strlen' ) ) );
	}

	/**
	 * Whether an address matches any rule.
	 *
	 * A domain rule also covers its subdomains: "example.com" matches
	 * "jane@mail.example.com".
	 *
	 * @since 1.2.0
	 * @param string   $email Email address.
	 * @param string[] $rules Rules from parse().
	 * @return bool
	 */
	public static function email_matches( $email, $rules ) {
		$email = strtolower( trim( (string) $email ) );
		$at    = strrpos( $email, '@' );

		if ( '' === $email || false === $at ) {
			return false;
		}

		$domain = substr( $email, $at + 1 );

		foreach ( (array) $rules as $rule ) {
			$rule = (string) $rule;

			if ( '' === $rule ) {
				continue;
			}

			// A full address.
			if ( '@' !== $rule[0] && false !== strpos( $rule, '@' ) ) {
				if ( $rule === $email ) {
					return true;
				}
				continue;
			}

			$rule_domain = ltrim( $rule, '@' );

			if ( '' === $rule_domain ) {
				continue;
			}

			if ( $domain === $rule_domain || substr( $domain, -( strlen( $rule_domain ) + 1 ) ) === '.' . $rule_domain ) {
				return true;
			}
		}

		return false;
	}
}
