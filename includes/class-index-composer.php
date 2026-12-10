<?php
/**
 * Index of active intentions, ready to paste into WhatsApp.
 *
 * @package DFXPRAY
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds each group's index of active and in-review intentions. Only the
 * summary written by a leader is ever published, never the full text.
 */
final class DFXPRAY_Index_Composer {

	use DFXPRAY_Singleton;

	/**
	 * Section keys, in order, mapped to the temporal type they hold.
	 */
	private const SECTIONS = array(
		'events'       => 'event',
		'deceased'     => 'deceased',
		'ongoing'      => 'ongoing',
		'thanksgiving' => 'thanksgiving',
	);

	/**
	 * Whether lines say who asks for each intention (the leaders' edition).
	 *
	 * @var bool
	 */
	private bool $for_leaders = false;

	/**
	 * Compose the index of a group.
	 *
	 * The daily edition leaves out the intentions kept for the monthly list;
	 * the monthly one has them all, by topic. The leaders' edition is the same
	 * text saying, after each person, who asks and their phone.
	 *
	 * @param int    $group_id    Group ID.
	 * @param string $edition     'daily' or 'monthly'.
	 * @param bool   $for_leaders Whether to say who asks for each intention.
	 */
	public function compose( int $group_id, string $edition = 'daily', bool $for_leaders = false ): string {
		$settings = DFXPRAY_Settings::get_instance();
		$monthly  = 'monthly' === $edition;

		return DFXPRAY_Templates::get_instance()->render(
			'index.php',
			array(
				'header'        => DFXPRAY_Formatter::get_instance()->fill( (string) $settings->get( $monthly ? 'monthly_header' : 'index_header', $group_id ) ),
				'footer'        => DFXPRAY_Formatter::get_instance()->fill( (string) $settings->get( 'index_footer', $group_id ) ),
				'sections'      => $this->sections( $group_id, $edition, $for_leaders ),
				'empty_message' => __( 'There are no active intentions.', 'dfx-prayer-intentions' ),
			)
		);
	}

	/**
	 * The sections of the index of a group, filtered, without the empty ones.
	 *
	 * @param int    $group_id    Group ID.
	 * @param string $edition     'daily' or 'monthly'.
	 * @param bool   $for_leaders Whether to say who asks for each intention.
	 * @return array[] Sections: key, title, emoji, lines.
	 */
	public function sections( int $group_id, string $edition = 'daily', bool $for_leaders = false ): array {
		$settings          = DFXPRAY_Settings::get_instance();
		$emojis            = (bool) $settings->get( 'index_section_emojis', $group_id );
		$listable          = DFXPRAY_Intentions::get_instance()->listable( $group_id );
		$monthly           = 'monthly' === $edition;
		$this->for_leaders = $for_leaders;

		if ( $monthly ) {
			$raw = $this->monthly_sections( $listable, $group_id );
		} else {
			$daily = array_values( array_filter( $listable, static fn( $i ) => 'monthly' !== $i['scope'] ) );
			$raw   = 'proposals' === $settings->get( 'index_layout', $group_id ) ? $this->proposal_sections( $daily, $group_id ) : $this->type_sections( $daily, $group_id );
		}
		$this->for_leaders = false;

		$sections = array();
		foreach ( $raw as $key => $lines ) {
			$section = array(
				'key'   => $key,
				'title' => $this->titles()[ $key ],
				'emoji' => $emojis ? $this->emojis()[ $key ] : '',
				'lines' => $lines,
			);

			/**
			 * Filters one section of the index. The dynamic part is the
			 * section key: events, deceased, ongoing or thanksgiving; with
			 * the "prayer proposals" layout, urgent, others, thanks or
			 * departed.
			 *
			 * @param array $section  Section: key, title, emoji, lines.
			 * @param int   $group_id Group ID.
			 */
			$section = apply_filters( "dfxpray_index_section_{$key}", $section, $group_id );

			if ( ! empty( $section['lines'] ) ) {
				$sections[] = $section;
			}
		}

		/**
		 * Filters every section of the index before rendering.
		 *
		 * @param array[] $sections Sections.
		 * @param int     $group_id Group ID.
		 */
		return apply_filters( 'dfxpray_index_sections', $sections, $group_id );
	}

	/**
	 * In the leaders' edition, who asks for an intention and their phone,
	 * to go after the person: " _(asked by Luis Gómez · +34600111222)_".
	 * Empty in the shared edition.
	 *
	 * @param array $intention Intention.
	 */
	private function asked_by( array $intention ): string {
		if ( ! $this->for_leaders ) {
			return '';
		}

		$phone = DFXPRAY_Formatter::get_instance()->requester_phone( $intention );
		$who   = trim( (string) $intention['requester_name'] ) . ( '' !== $phone ? ' · ' . $phone : '' );

		/* translators: %s: who asks for the intention, with their phone when known ("Luis Gómez · +34600111222"). */
		return ' _(' . sprintf( __( 'asked by %s', 'dfx-prayer-intentions' ), $who ) . ')_';
	}

	/**
	 * A full line, and in the leaders' edition who asks.
	 *
	 * @param array $intention     Intention.
	 * @param bool  $priority_mark Whether high priority is marked.
	 */
	private function line( array $intention, bool $priority_mark = true ): string {
		return DFXPRAY_Formatter::get_instance()->line( $intention, $priority_mark ) . $this->asked_by( $intention );
	}

	/**
	 * The person of a line, and in the leaders' edition who asks.
	 *
	 * @param array $intention Intention.
	 */
	private function person( array $intention ): string {
		return DFXPRAY_Formatter::get_instance()->person( $intention ) . $this->asked_by( $intention );
	}

	/**
	 * The departed (not members) whose anniversary is remembered today, even
	 * after their intention closed: "Abuela, madre de Luis: on the
	 * anniversary of their death († 2025)".
	 *
	 * @param int $group_id Group ID.
	 * @return string[]
	 */
	private function intention_anniversary_lines( int $group_id ): array {
		$today = DFXPRAY_Clock::get_instance()->today();
		$lines = array();

		foreach ( DFXPRAY_Intentions::get_instance()->anniversaries( $group_id ) as $intention ) {
			$date = (string) $intention['reference_date'];
			if ( '' !== $date && substr( $date, 5 ) === substr( $today, 5 ) && $date < $today ) {
				/* translators: 1: the departed person, 2: year of the death. */
				$lines[] = sprintf( __( '%1$s: on the anniversary of their death († %2$s)', 'dfx-prayer-intentions' ), $this->person( $intention ), substr( $date, 0, 4 ) );
			}
		}

		return $lines;
	}

	/**
	 * Lines of the layout by type: one section per kind of intention.
	 *
	 * @param array[] $intentions Listable intentions.
	 * @param int     $group_id   Group ID.
	 * @return array<string, string[]> Section key => lines.
	 */
	private function type_sections( array $intentions, int $group_id ): array {
		$by_type = array_fill_keys( array_values( self::SECTIONS ), array() );

		foreach ( $intentions as $intention ) {
			$by_type[ $intention['type'] ][] = $intention;
		}

		$sections = array();
		foreach ( self::SECTIONS as $key => $type ) {
			$sections[ $key ] = array_map( array( $this, 'line' ), $this->sort( $by_type[ $type ] ) );
		}
		$sections['deceased'] = array_merge( $this->intention_anniversary_lines( $group_id ), $sections['deceased'] );

		return $sections;
	}

	/**
	 * Lines of the "prayer proposals" layout, the daily message: in
	 * "Especially", the news (registered, approved, reopened, dead or with a news
	 * update since the day before): the immediate ones (any kind), the departed of the day before and the anniversaries of
	 * a death, then the birthdays, then the other news and the urgent ones
	 * (high priority), each block apart; the people whose health we pray for (only their
	 * names, our brothers first), the rest, current affairs, the thanksgivings
	 * of the last day, and the departed of the last week. Other intentions sharing a summary
	 * go in one line: "Problemas de salud: Marina, …; Irene, …".
	 *
	 * @param array[] $intentions Listable intentions.
	 * @param int     $group_id   Group ID.
	 * @return array<string, string[]> Section key => lines.
	 */
	private function proposal_sections( array $intentions, int $group_id ): array {
		$since   = (int) DFXPRAY_Settings::get_instance()->get( 'daily_news_days', $group_id ) > 0 ? $this->departed_since( 'daily_news_days', $group_id ) : '9999-12-31';
		$revived = $this->revived_since( $group_id, $since );
		// News from the day it reaches the list: approved, or written down by a leader, however old the request.
		$arrived = static fn( $i ) => substr( max( (string) $i['created_at'], (string) $i['activated_at'] ), 0, 10 );
		// A death is news from its day too: an old intention turned into a departed one.
		$died    = static fn( $i ) => 'deceased' === $i['type'] && (string) ( $i['reference_date'] ?? '' ) >= $since;
		$is_news = static fn( $i ) => 'thanksgiving' !== $i['type'] && 'immediate' !== $i['priority'] && ( $arrived( $i ) >= $since || $died( $i ) || isset( $revived[ $i['id'] ] ) );
		$news    = $this->sort( array_values( array_filter( $intentions, $is_news ) ) );
		$buckets = $this->buckets( array_values( array_filter( $intentions, static fn( $i ) => ! $is_news( $i ) ) ), $this->departed_since( 'daily_deceased_days', $group_id ) );
		// A thanksgiving goes in as many daily messages as the setting says (1, only one),
		// from the day of the good news, or from when it reached the list if later.
		$thanks  = $this->thanks_since( $group_id );
		$thanked = array_values(
			array_filter(
				$buckets['thanks'],
				static fn( $i ) => max( (string) ( $i['reference_date'] ?? '' ) . ' 00:00:00', (string) $i['created_at'], (string) $i['activated_at'] ) >= $thanks
			)
		);

		$news_departed = array_values( array_filter( $news, static fn( $i ) => 'deceased' === $i['type'] ) );
		$news_serious  = array_values( array_filter( $news, static fn( $i ) => 'deceased' !== $i['type'] ) );

		return array(
			'urgent'   => $this->apart(
				array_merge( $this->grouped_lines( $buckets['first'] ), $this->grouped_lines( $news_departed ), $this->anniversary_lines( $group_id ), $this->intention_anniversary_lines( $group_id ) ),
				$this->birthday_lines( $group_id ),
				array_merge( $this->grouped_lines( $news_serious ), $this->grouped_lines( $buckets['urgent'] ) )
			),
			'health'   => array_map( array( $this, 'person' ), $buckets['health'] ),
			'others'   => $this->grouped_lines( array_merge( $buckets['general'], $buckets['studies'], $buckets['economic'] ) ),
			'current'  => $this->grouped_lines( $buckets['current'] ),
			'thanks'   => $this->grouped_lines( $thanked ),
			'departed' => array_map( fn( $intention ) => $this->line( $intention, false ), $buckets['departed'] ),
		);
	}

	/**
	 * The intentions that are news again since a day: they got an update
	 * marked as news, or were reopened.
	 *
	 * @param int    $group_id Group ID.
	 * @param string $since    Y-m-d.
	 * @return array<int, true> Intention ID => true.
	 */
	private function revived_since( int $group_id, string $since ): array {
		$ids = array_column( DFXPRAY_Updates::get_instance()->news_since( $group_id, $since . ' 00:00:00' ), 'intention_id' );

		foreach ( DFXPRAY_Log::get_instance()->for_group( $group_id, array( 'intention_reopened' ) ) as $entry ) {
			if ( substr( (string) $entry['created_at'], 0, 10 ) >= $since ) {
				$ids[] = $entry['intention_id'];
			}
		}

		return array_fill_keys( array_map( 'intval', $ids ), true );
	}

	/**
	 * Lines of the monthly list, read at the monthly adoration: every
	 * intention, by topic, with the thanks and the departed of the month
	 * (thanks already closed included) and a standing line for those who
	 * study or look for work.
	 *
	 * @param array[] $intentions Listable intentions.
	 * @param int     $group_id   Group ID.
	 * @return array<string, string[]> Section key => lines.
	 */
	private function monthly_sections( array $intentions, int $group_id ): array {
		$buckets = $this->monthly_buckets( $intentions, $group_id );
		$lines   = fn( array $items ): array => array_map( fn( $intention ) => $this->line( $intention, false ), $items );

		return array(
			'urgent'   => $lines( array_merge( $buckets['first'], $buckets['urgent'] ) ),
			'sick'     => $lines( $buckets['health'] ),
			'studies'  => array_merge( $lines( $buckets['studies'] ), array( __( 'For those who study, sit exams or look for work', 'dfx-prayer-intentions' ) ) ),
			'economic' => $lines( $buckets['economic'] ),
			'general'  => $lines( $buckets['general'] ),
			'current'  => $lines( $buckets['current'] ),
			'thanks'   => $lines( $buckets['thanks'] ),
			'departed' => $lines( $buckets['departed'] ),
		);
	}

	/**
	 * The intentions of the monthly list of a group, in its buckets: first
	 * (immediate), urgent, health, studies, economic, general, current,
	 * thanks (closed ones of the month too) and departed of the month.
	 *
	 * @param int $group_id Group ID.
	 * @return array<string, array[]>
	 */
	public function monthly_intentions( int $group_id ): array {
		return $this->monthly_buckets( DFXPRAY_Intentions::get_instance()->listable( $group_id ), $group_id );
	}

	/**
	 * The buckets of the monthly list, from the listable intentions plus the
	 * thanksgivings closed within the month.
	 *
	 * @param array[] $intentions Listable intentions.
	 * @param int     $group_id   Group ID.
	 * @return array<string, array[]>
	 */
	private function monthly_buckets( array $intentions, int $group_id ): array {
		$since  = $this->departed_since( 'monthly_thanks_days', $group_id );
		$closed = DFXPRAY_Intentions::get_instance()->query(
			$group_id,
			array(
				'status' => 'closed',
				'type'   => 'thanksgiving',
			)
		);
		$closed = array_filter( $closed, static fn( $i ) => ( $i['reference_date'] ?? substr( (string) $i['created_at'], 0, 10 ) ) >= $since );

		return $this->buckets( array_merge( $intentions, $closed ), $this->departed_since( 'deceased_days', $group_id ) );
	}

	/**
	 * Blocks of lines with a blank line between them, leaving out the empty
	 * ones: "Especially" keeps the departed, the birthdays and the serious
	 * intentions apart. The template prints an empty line as a blank line.
	 *
	 * @param string[] ...$blocks Blocks of lines.
	 * @return string[]
	 */
	private function apart( array ...$blocks ): array {
		$lines = array();

		foreach ( array_filter( $blocks ) as $block ) {
			if ( $lines ) {
				$lines[] = '';
			}
			$lines = array_merge( $lines, array_values( $block ) );
		}

		return $lines;
	}

	/**
	 * How a member is named in the daily message, with the group prefix;
	 * namesakes carry their surname. Null when the group turned the
	 * birthdays and anniversaries off.
	 *
	 * @param int $group_id Group ID.
	 * @return callable|null
	 */
	private function member_namer( int $group_id ): ?callable {
		$settings = DFXPRAY_Settings::get_instance();
		if ( ! $settings->get( 'daily_birthdays', $group_id ) ) {
			return null;
		}

		$prefix = trim( (string) $settings->get( 'member_prefix', $group_id ) );
		$short  = DFXPRAY_Members::get_instance()->short_names( $group_id );

		return static fn( array $member ): string => trim( $prefix . ' ' . $short[ $member['id'] ] );
	}

	/**
	 * The members who celebrate their birthday today, all in one line:
	 * "N.H. Ramón García and N.H. Teo: on their birthday".
	 *
	 * @param int $group_id Group ID.
	 * @return string[]
	 */
	private function birthday_lines( int $group_id ): array {
		$name = $this->member_namer( $group_id );
		if ( ! $name ) {
			return array();
		}

		$birthdays = array_map( $name, DFXPRAY_Members::get_instance()->birthdays_on( $group_id, DFXPRAY_Clock::get_instance()->today() ) );
		if ( 1 === count( $birthdays ) ) {
			/* translators: %s: the member, as he is called ("N.H. Ramón"). */
			return array( sprintf( __( '%s: on his birthday', 'dfx-prayer-intentions' ), $birthdays[0] ) );
		}
		if ( $birthdays ) {
			$last = array_pop( $birthdays );
			/* translators: 1: members, separated by commas ("N.H. Ramón, N.H. Teo"), 2: the last member ("N.H. Luis"). */
			return array( sprintf( __( '%1$s and %2$s: on their birthday', 'dfx-prayer-intentions' ), implode( ', ', $birthdays ), $last ) );
		}

		return array();
	}

	/**
	 * The members who died on this day of an earlier year: "N.H. Juan: on
	 * the anniversary of his death († 2024)". They go with the departed.
	 *
	 * @param int $group_id Group ID.
	 * @return string[]
	 */
	private function anniversary_lines( int $group_id ): array {
		$name = $this->member_namer( $group_id );
		if ( ! $name ) {
			return array();
		}

		return array_map(
			/* translators: 1: the member, as he is called ("N.H. Juan"), 2: year of his death. */
			static fn( array $member ): string => sprintf( __( '%1$s: on the anniversary of his death († %2$s)', 'dfx-prayer-intentions' ), $name( $member ), substr( $member['death_date'], 0, 4 ) ),
			DFXPRAY_Members::get_instance()->death_anniversaries_on( $group_id, DFXPRAY_Clock::get_instance()->today() )
		);
	}

	/**
	 * Moment from which thanksgivings go in the daily message. Leaders mark
	 * each message as sent to the group (DFXPRAY_Shares): what reached the
	 * list after the last one shared goes in the next, so nothing written
	 * down after the day's message is lost, and a day without sharing loses
	 * nothing either. Until a group has marked enough messages, the days
	 * count from midnight.
	 *
	 * @param int $group_id Group ID.
	 */
	private function thanks_since( int $group_id ): string {
		$days = (int) DFXPRAY_Settings::get_instance()->get( 'daily_thanks_days', $group_id );
		if ( $days < 1 ) {
			return '9999-12-31 23:59:59';
		}

		$shared = DFXPRAY_Shares::get_instance()->since( $group_id, $days );
		if ( null !== $shared ) {
			return $shared;
		}

		$clock = DFXPRAY_Clock::get_instance();

		return $clock->local( $clock->today() )->modify( '-' . ( $days - 1 ) . ' days' )->format( 'Y-m-d H:i:s' );
	}

	/**
	 * First day whose departed (or thanksgivings) still appear, after a
	 * deadline setting.
	 *
	 * @param string $setting  A setting with a number of days (deceased_days, daily_thanks_days…).
	 * @param int    $group_id Group ID.
	 */
	private function departed_since( string $setting, int $group_id ): string {
		$clock = DFXPRAY_Clock::get_instance();

		return $clock->local( $clock->today() )->modify( '-' . DFXPRAY_Settings::get_instance()->get( $setting, $group_id ) . ' days' )->format( 'Y-m-d' );
	}

	/**
	 * Sort intentions into the buckets of the messages: the immediate ones
	 * (whatever their kind or age), urgent ones, then
	 * by topic, thanksgivings, and the departed since a day.
	 *
	 * @param array[] $intentions Intentions.
	 * @param string  $since      Y-m-d: older departed are left out.
	 * @return array<string, array[]>
	 */
	private function buckets( array $intentions, string $since ): array {
		$buckets = array_fill_keys( array( 'first', 'urgent', 'health', 'studies', 'economic', 'general', 'current', 'thanks', 'departed' ), array() );

		foreach ( $this->sort( $intentions ) as $intention ) {
			if ( 'immediate' === $intention['priority'] ) {
				$buckets['first'][] = $intention;
			} elseif ( 'deceased' === $intention['type'] ) {
				if ( (string) $intention['reference_date'] >= $since ) {
					$buckets['departed'][] = $intention;
				}
			} elseif ( 'thanksgiving' === $intention['type'] ) {
				$buckets['thanks'][] = $intention;
			} elseif ( 'high' === $intention['priority'] ) {
				$buckets['urgent'][] = $intention;
			} else {
				$buckets[ '' === $intention['topic'] ? 'general' : $intention['topic'] ][] = $intention;
			}
		}

		// Our brothers first, then everyone else, each in their order.
		$buckets['health'] = array_merge(
			array_values( array_filter( $buckets['health'], static fn( $i ) => $i['beneficiary_is_member'] ) ),
			array_values( array_filter( $buckets['health'], static fn( $i ) => ! $i['beneficiary_is_member'] ) )
		);

		return $buckets;
	}

	/**
	 * Lines without priority mark, joining intentions that share a summary
	 * (and have no date) into one line, where the first of them was.
	 *
	 * @param array[] $intentions Sorted intentions.
	 * @return string[]
	 */
	private function grouped_lines( array $intentions ): array {
		$formatter = DFXPRAY_Formatter::get_instance();
		$groups    = array();

		foreach ( $intentions as $intention ) {
			$key              = '' === $formatter->date_suffix( $intention ) ? mb_strtolower( trim( $intention['summary'] ) ) : 'id:' . $intention['id'];
			$groups[ $key ][] = $intention;
		}

		$lines = array();
		foreach ( $groups as $group ) {
			if ( 1 === count( $group ) ) {
				$lines[] = $this->line( $group[0], false );
				continue;
			}

			$summary = trim( $group[0]['summary'] );
			$lines[] = mb_strtoupper( mb_substr( $summary, 0, 1 ) ) . mb_substr( $summary, 1 ) . ': ' . implode( '; ', array_map( array( $this, 'person' ), $group ) );
		}

		return $lines;
	}

	/**
	 * Whether the text is too long to paste comfortably.
	 *
	 * @param string $text Text.
	 */
	public function is_too_long( string $text ): bool {
		return mb_strlen( $text ) > DFXPRAY_Settings::INDEX_LENGTH_WARNING;
	}

	/**
	 * Section titles.
	 *
	 * @return array<string, string>
	 */
	public function titles(): array {
		return array(
			'events'       => __( 'Upcoming events', 'dfx-prayer-intentions' ),
			'deceased'     => __( 'For our departed', 'dfx-prayer-intentions' ),
			'ongoing'      => __( 'The sick and difficult situations', 'dfx-prayer-intentions' ),
			'thanksgiving' => __( 'Thanksgiving', 'dfx-prayer-intentions' ),
			'urgent'       => __( 'Especially', 'dfx-prayer-intentions' ),
			'others'       => __( 'Also for', 'dfx-prayer-intentions' ),
			'thanks'       => __( 'We give thanks', 'dfx-prayer-intentions' ),
			'departed'     => __( 'For our departed', 'dfx-prayer-intentions' ),
			'health'       => __( 'For the health of', 'dfx-prayer-intentions' ),
			'current'      => _x( 'We also pray for', 'heading of the current affairs section', 'dfx-prayer-intentions' ),
			'sick'         => __( 'For the sick', 'dfx-prayer-intentions' ),
			'studies'      => __( 'Studies, exams and job interviews', 'dfx-prayer-intentions' ),
			'economic'     => __( 'Economic or legal problems', 'dfx-prayer-intentions' ),
			'general'      => __( 'Other intentions', 'dfx-prayer-intentions' ),
		);
	}

	/**
	 * Section emojis.
	 *
	 * @return array<string, string>
	 */
	private function emojis(): array {
		return array(
			'events'       => '📅',
			'deceased'     => '🕯️',
			'ongoing'      => '🤲',
			'thanksgiving' => '🙌',
			'urgent'       => '❗',
			'others'       => '🤲',
			'thanks'       => '🙌',
			'departed'     => '🕯️',
			'health'       => '🤲',
			'current'      => '🌍',
			'sick'         => '🤲',
			'studies'      => '📚',
			'economic'     => '⚖️',
			'general'      => '🙏',
		);
	}

	/**
	 * Higher priority first, then by reference date (activation date when none).
	 *
	 * @param array[] $intentions Intentions.
	 * @return array[]
	 */
	public function sort( array $intentions ): array {
		usort(
			$intentions,
			static function ( $a, $b ) {
				$priority = DFXPRAY_Intentions::priority_rank( $b ) <=> DFXPRAY_Intentions::priority_rank( $a );
				if ( 0 !== $priority ) {
					return $priority;
				}

				$date_a = ( $a['reference_date'] ?? substr( (string) $a['activated_at'], 0, 10 ) ) . ' ' . ( $a['reference_time'] ?? '' );
				$date_b = ( $b['reference_date'] ?? substr( (string) $b['activated_at'], 0, 10 ) ) . ' ' . ( $b['reference_time'] ?? '' );

				return strcmp( $date_a, $date_b ) ?: $a['id'] <=> $b['id'];
			}
		);

		return $intentions;
	}
}
