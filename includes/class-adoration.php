<?php
/**
 * Material for the prayers of the monthly adoration.
 *
 * @package DFXPRAY
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The intentions of the monthly list, ready for someone to write the
 * prayers read before the Blessed Sacrament: members named as "our
 * brother", the departed ordered by kinship (our brothers, their close
 * family, the rest of their family, friends and acquaintances), nobody who
 * is just an anonymous relative of an anonymous person, and the group's
 * fixed texts (introduction, closing petitions and ending). Grouping the
 * petitions and writing them is left to whoever reads it.
 */
final class DFXPRAY_Adoration {

	use DFXPRAY_Singleton;

	/**
	 * Kinship ranks of the departed, from the first to go.
	 */
	public const KINSHIP = array( 'member', 'direct', 'family', 'other' );

	/**
	 * The material of a group for this month's adoration.
	 *
	 * @param int $group_id Group ID.
	 * @return array{month: string, intro: string, closing: string, ending: string, departed: array[], urgent: array[], sick: array[], studies: array[], economic: array[], general: array[], current: array[], thanks: array[]}
	 */
	public function material( int $group_id ): array {
		$settings = DFXPRAY_Settings::get_instance();
		$buckets  = DFXPRAY_Index_Composer::get_instance()->monthly_intentions( $group_id );
		$clock    = DFXPRAY_Clock::get_instance();

		// The immediate ones go with their own kind here: nothing is read first.
		$first    = $buckets['first'];
		$departed = array_merge( array_filter( $first, static fn( $i ) => 'deceased' === $i['type'] ), $buckets['departed'] );
		$thanks   = array_merge( $buckets['thanks'], array_filter( $first, static fn( $i ) => 'thanksgiving' === $i['type'] ) );
		$urgent   = array_merge( array_filter( $first, static fn( $i ) => ! in_array( $i['type'], array( 'deceased', 'thanksgiving' ), true ) ), $buckets['urgent'] );

		$departed = $this->items( $departed, $group_id );
		$rank     = array_flip( self::KINSHIP );
		usort( $departed, static fn( $a, $b ) => array( $rank[ $a['kinship'] ], $a['date'] ) <=> array( $rank[ $b['kinship'] ], $b['date'] ) );

		return array(
			'month'    => wp_date( 'F', $clock->local( $clock->today() )->getTimestamp() ),
			'intro'    => (string) $settings->get( 'adoration_intro', $group_id ),
			'closing'  => (string) $settings->get( 'adoration_closing', $group_id ),
			'ending'   => (string) $settings->get( 'adoration_ending', $group_id ),
			'departed' => $departed,
			'urgent'   => $this->items( $urgent, $group_id ),
			'sick'     => $this->items( $buckets['health'], $group_id ),
			'studies'  => $this->items( $buckets['studies'], $group_id, false ),
			'economic' => $this->items( $buckets['economic'], $group_id, false ),
			'general'  => $this->items( $buckets['general'], $group_id, false ),
			'current'  => $this->items( $buckets['current'], $group_id, false ),
			'thanks'   => $this->items( $thanks, $group_id, false ),
		);
	}

	/**
	 * The intentions as items to pray for. Among the departed and the sick,
	 * who are people, the anonymous ones are left out; other sections may
	 * pray for something ("The confirmations in the parish").
	 *
	 * @param array[] $intentions     Intentions.
	 * @param int     $group_id       Group ID.
	 * @param bool    $only_named     Whether to leave out the anonymous.
	 * @return array[] Items: id, type, topic, priority, person, summary, date, kinship.
	 */
	private function items( array $intentions, int $group_id, bool $only_named = true ): array {
		$items = array();

		foreach ( $intentions as $intention ) {
			$person = $this->person( $intention, $group_id );
			if ( null === $person ) {
				continue;
			}

			$kinship = $this->kinship( $intention, $person, $group_id );
			if ( $only_named && 'direct' !== $kinship && $this->is_anonymous( $person ) ) {
				continue;
			}

			$items[] = array(
				'id'       => (int) $intention['id'],
				'type'     => $intention['type'],
				'topic'    => $intention['topic'],
				'priority' => $intention['priority'],
				'person'   => $person,
				'summary'  => DFXPRAY_Formatter::get_instance()->summary_without_name( $intention ),
				'date'     => (string) ( $intention['reference_date'] ?? '' ),
				'kinship'  => $kinship,
			);
		}

		return $items;
	}

	/**
	 * Who an intention is for, members named with the adoration's prefix
	 * ("our brother"), also where a leader wrote the group's own ("N.H.")
	 * in a visible name. Null when nothing about them may appear.
	 *
	 * @param array $intention Intention.
	 * @param int   $group_id  Group ID.
	 */
	private function person( array $intention, int $group_id ): ?string {
		$settings = DFXPRAY_Settings::get_instance();
		$prefix   = trim( (string) $settings->get( 'adoration_member_prefix', $group_id ) );
		$person   = DFXPRAY_Discretion::get_instance()->describe( $intention, $prefix );
		if ( null === $person ) {
			return null;
		}

		$group_prefix = trim( (string) $settings->get( 'member_prefix', $group_id ) );
		if ( '' !== $group_prefix && $group_prefix !== $prefix ) {
			$person = (string) preg_replace( '/(?<![\p{L}.])' . preg_quote( $group_prefix, '/' ) . '(?=\s)/u', $prefix, $person );
		}

		return trim( $person );
	}

	/**
	 * How close someone is to the group: a member, close family of a member
	 * (parent, child, sibling, spouse), other family of a member, or anyone
	 * else (friends, acquaintances, relatives of a member's friends).
	 *
	 * @param array  $intention Intention.
	 * @param string $person    Who it is for, as read.
	 * @param int    $group_id  Group ID.
	 */
	private function kinship( array $intention, string $person, int $group_id ): string {
		if ( ! empty( $intention['beneficiary_is_member'] ) || ( ! empty( $intention['beneficiary_is_requester'] ) && ! empty( $intention['requester_is_member'] ) ) ) {
			return 'member';
		}

		$prefix = trim( (string) DFXPRAY_Settings::get_instance()->get( 'adoration_member_prefix', $group_id ) );
		$at     = '' === $prefix ? false : mb_stripos( $person, ' ' . $prefix . ' ' );
		if ( false === $at ) {
			return 'other';
		}

		// What comes before the member: "Felisa, mother of" or "The daughter of".
		$head  = mb_substr( $person, 0, $at );
		$comma = mb_strrpos( $head, ', ' );
		$head  = false === $comma ? $this->without_article( $head ) : mb_substr( $head, $comma + 2 );
		$words = preg_split( '/\s+/u', mb_strtolower( trim( $head ) ) );

		// Only one link to the member: "mother of", not "daughter of a friend of".
		if ( 2 !== count( $words ) ) {
			return 'other';
		}
		if ( in_array( $words[0], $this->words( __( 'father,mother,son,daughter,brother,sister,husband,wife', 'dfx-prayer-intentions' ) ), true ) ) {
			return 'direct';
		}
		if ( in_array( $words[0], $this->words( __( 'grandfather,grandmother,grandson,granddaughter,uncle,aunt,nephew,niece,cousin,brother-in-law,sister-in-law,father-in-law,mother-in-law,son-in-law,daughter-in-law', 'dfx-prayer-intentions' ) ), true ) ) {
			return 'family';
		}

		return 'other';
	}

	/**
	 * Whether someone has no name of their own: "The brother of a sister".
	 *
	 * @param string $person Who it is for, as read.
	 */
	private function is_anonymous( string $person ): bool {
		return $this->without_article( $person ) !== $person;
	}

	/**
	 * A text without its leading article, if it has one.
	 *
	 * @param string $text Text.
	 */
	private function without_article( string $text ): string {
		$parts = preg_split( '/\s+/u', trim( $text ), 2 );

		if ( 2 === count( $parts ) && in_array( mb_strtolower( $parts[0] ), $this->words( _x( 'the,a,an', 'articles that start a description of someone with no name', 'dfx-prayer-intentions' ) ), true ) ) {
			return $parts[1];
		}

		return trim( $text );
	}

	/**
	 * A comma-separated list of words, lowercase.
	 *
	 * @param string $words Words.
	 * @return string[]
	 */
	private function words( string $words ): array {
		return array_filter( array_map( static fn( $word ) => mb_strtolower( trim( $word ) ), explode( ',', $words ) ) );
	}
}
