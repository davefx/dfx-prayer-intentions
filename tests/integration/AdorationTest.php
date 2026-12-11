<?php
/**
 * Tests for the material of the monthly adoration.
 *
 * @package DFXPRAY
 */

/**
 * The month's intentions, ready for someone to write the prayers read at
 * the adoration: the departed by kinship, members as "our brother", no
 * anonymous strangers, and the group's fixed texts.
 */
class AdorationTest extends DFXPRAY_Test_Case {

	use DFXPRAY_Intention_Factory;

	/**
	 * A group whose members are "N.H.".
	 *
	 * @var int
	 */
	private int $group;

	/**
	 * Set up: Thursday 24 September 2026.
	 */
	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'Europe/Madrid' );
		$this->freeze_time( '2026-09-24 10:00' );
		$this->group = $this->make_group();
		DFXPRAY_Settings::get_instance()->save_group( $this->group, array( 'member_prefix' => 'N.H.' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * A departed person asked for by a member.
	 *
	 * @param string $requester    Member who asks.
	 * @param array  $overrides    Field overrides.
	 * @param string $died_on      Y-m-d.
	 */
	private function departed( string $requester, array $overrides, string $died_on ): int {
		return $this->make_active(
			$this->group,
			array_merge(
				array(
					'requester_name'      => $requester,
					'requester_is_member' => true,
					'type'                => 'deceased',
					'reference_date'      => $died_on,
					'summary'             => 'rest in peace',
				),
				$overrides
			)
		);
	}

	/**
	 * Persons of a section of the material.
	 *
	 * @param array  $material Material.
	 * @param string $section  Section key.
	 * @return string[]
	 */
	private function persons( array $material, string $section ): array {
		return array_column( $material[ $section ], 'person' );
	}

	/**
	 * The departed go our brothers first, then their parents, children,
	 * siblings and spouses, then the rest of their family, then friends and
	 * acquaintances; anonymous relatives of anonymous people are left out.
	 */
	public function test_departed_by_kinship_without_anonymous_strangers(): void {
		$this->departed(
			'Teo',
			array(
				'beneficiary_name' => 'Antonio',
				'relationship'     => 'friend of',
			),
			'2026-09-20'
		);
		$this->departed(
			'Juan',
			array(
				'beneficiary_name' => 'Manuel',
				'relationship'     => 'nephew of',
			),
			'2026-09-21'
		);
		$this->departed(
			'Borja',
			array(
				'beneficiary_name' => 'Felisa',
				'relationship'     => 'mother of',
			),
			'2026-09-22'
		);
		$this->departed(
			'David',
			array(
				'beneficiary_name'       => 'Felipe Bachiller',
				'beneficiary_first_name' => 'Felipe Bachiller',
				'beneficiary_is_member'  => true,
				'relationship'           => '',
			),
			'2026-09-23'
		);
		$this->departed(
			'Luis',
			array(
				'beneficiary_name'         => 'Brother',
				'beneficiary_display_name' => 'The brother of a sister of Emmaus',
				'relationship'             => '',
			),
			'2026-09-23'
		);

		$material = DFXPRAY_Adoration::get_instance()->material( $this->group );

		$this->assertSame(
			array(
				'our brother Felipe Bachiller',
				'Felisa, mother of our brother Borja',
				'Manuel, nephew of our brother Juan',
				'Antonio, friend of our brother Teo',
			),
			$this->persons( $material, 'departed' )
		);
		$this->assertSame( array( 'member', 'direct', 'family', 'other' ), array_column( $material['departed'], 'kinship' ) );
		$this->assertSame( 'rest in peace', $material['departed'][0]['summary'] );
		$this->assertSame( '2026-09-23', $material['departed'][0]['date'] );
	}

	/**
	 * Someone without a name stays when they are close family of a brother
	 * who prefers not to give it; not when nobody knows who they are.
	 */
	public function test_unnamed_close_family_of_a_brother_stays(): void {
		$member = array(
			'requester_is_member' => true,
			'topic'               => 'health',
			'summary'             => 'depression',
		);
		$this->make_active(
			$this->group,
			$member + array(
				'requester_name'           => 'Axel',
				'beneficiary_name'         => 'Daughter',
				'beneficiary_display_name' => 'The daughter of N.H. Axel',
				'relationship'             => '',
			)
		);
		$this->make_active(
			$this->group,
			$member + array(
				'requester_name'           => 'Pablo',
				'beneficiary_name'         => 'Neighbour',
				'beneficiary_display_name' => 'A friend of a neighbour of N.H. Pablo',
				'relationship'             => '',
			)
		);
		$this->make_active(
			$this->group,
			$member + array(
				'requester_name'   => 'Ramón',
				'beneficiary_name' => 'José',
				'relationship'     => 'friend of',
			)
		);

		$this->assertSame(
			array( 'The daughter of our brother Axel', 'José, friend of our brother Ramón' ),
			$this->persons( DFXPRAY_Adoration::get_instance()->material( $this->group ), 'sick' )
		);
	}

	/**
	 * Only people are left out for having no name: an intention for
	 * something ("The confirmations in the parish") stays.
	 */
	public function test_intentions_for_something_are_not_anonymous(): void {
		$this->make_active(
			$this->group,
			array(
				'requester_name'           => 'David',
				'requester_is_member'      => true,
				'beneficiary_name'         => 'Confirmations',
				'beneficiary_display_name' => 'The confirmations in the parish',
				'relationship'             => '',
				'summary'                  => 'for all who are confirmed',
			)
		);

		$this->assertSame( array( 'The confirmations in the parish' ), $this->persons( DFXPRAY_Adoration::get_instance()->material( $this->group ), 'general' ) );
	}

	/**
	 * The sections of the monthly list, each with person, summary and
	 * priority; the urgent ones apart, the departed always with the
	 * departed, the thanks of the month, and the group's fixed texts.
	 */
	public function test_sections_and_fixed_texts(): void {
		$member = array( 'requester_is_member' => true );
		$urgent = $this->make_active(
			$this->group,
			$member + array(
				'requester_name'   => 'Carlos',
				'beneficiary_name' => 'Beatriz',
				'relationship'     => 'daughter of',
				'topic'            => 'health',
				'summary'          => 'after her transplant',
			)
		);
		DFXPRAY_Intentions::get_instance()->set_priority( $urgent, 'high' );
		$dead = $this->departed(
			'Javier',
			array(
				'beneficiary_name' => 'Juan',
				'relationship'     => 'uncle of',
			),
			'2026-09-22'
		);
		DFXPRAY_Intentions::get_instance()->set_priority( $dead, 'immediate' );
		$this->make_active(
			$this->group,
			$member + array(
				'requester_name'           => 'Hernán',
				'beneficiary_is_requester' => true,
				'topic'                    => 'economic',
				'summary'                  => 'work troubles',
			)
		);
		$this->make_active(
			$this->group,
			$member + array(
				'requester_name'           => 'Carlos Remacha',
				'requester_first_name'     => 'Carlos Remacha',
				'beneficiary_is_requester' => true,
				'type'                     => 'thanksgiving',
				'summary'                  => 'his back is better',
			)
		);

		$material = DFXPRAY_Adoration::get_instance()->material( $this->group );

		$this->assertSame( array( 'Beatriz, daughter of our brother Carlos' ), $this->persons( $material, 'urgent' ) );
		$this->assertSame( 'high', $material['urgent'][0]['priority'] );
		$this->assertSame( 'health', $material['urgent'][0]['topic'] );
		$this->assertSame( array( 'Juan, uncle of our brother Javier' ), $this->persons( $material, 'departed' ) );
		$this->assertSame( array( 'our brother Hernán' ), $this->persons( $material, 'economic' ) );
		$this->assertSame( array( 'our brother Carlos Remacha' ), $this->persons( $material, 'thanks' ) );
		$this->assertSame( array(), $material['sick'] );
		$this->assertSame( 'September', $material['month'] );
		$this->assertStringStartsWith( 'Lord Jesus, present in the Blessed Sacrament', $material['intro'] );
		$this->assertStringContainsString( 'vocations to the priesthood and the religious life', $material['closing'] );
		$this->assertStringEndsWith( 'Amen.', $material['ending'] );

		DFXPRAY_Settings::get_instance()->save_group(
			$this->group,
			array(
				'member_prefix'           => 'N.H.',
				'adoration_member_prefix' => 'brother',
				'adoration_intro'         => 'Lord, tonight…',
				'adoration_closing'       => 'For vocations.',
				'adoration_ending'        => 'Amen.',
			)
		);
		$material = DFXPRAY_Adoration::get_instance()->material( $this->group );

		$this->assertSame( array( 'Juan, uncle of brother Javier' ), $this->persons( $material, 'departed' ) );
		$this->assertSame( array( 'Lord, tonight…', 'For vocations.', 'Amen.' ), array( $material['intro'], $material['closing'], $material['ending'] ) );
	}
}
