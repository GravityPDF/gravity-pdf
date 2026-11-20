<?php
declare( strict_types=1 );

namespace GFPDF\View;

use GFPDF\Statics\Deprecation;
use GFPDF\Tests\Integration\TestCase;

/**
 * @package     Gravity PDF
 * @copyright   Copyright (c) 2026, Blue Liquid Designs
 * @license     http://opensource.org/licenses/gpl-2.0.php GNU Public License
 */

/**
 * Class Test_View_System_Report
 *
 * @package GFPDF\View
 *
 * @group   view
 * @group   system-report
 */
class Test_View_System_Report extends TestCase {
	/**
	 * @var View_System_Report
	 */
	protected $view;

	public function set_up(): void {
		parent::set_up();

		$this->view = new View_System_Report();
	}

	public function test_memory_limit_success() {
		$this->setExpectedDeprecated( View_System_Report::class . '::memory_limit_markup' );

		$this->assertStringContainsString( 'Unlimited', $this->view->memory_limit_markup( -1 ) );
		$this->assertStringContainsString( '128MB', $this->view->memory_limit_markup( 128 ) );

		$output = $this->view->memory_limit_markup( 96 );

		$this->assertStringContainsString( '96MB', $output );
		$this->assertStringContainsString( 'you have at least 128MB', $output );
	}

	public function test_temp_folder_protected_success() {
		$this->setExpectedDeprecated( View_System_Report::class . '::get_temp_folder_protected' );

		$this->assertStringNotContainsString( 'temporary directory is publicly accessible', $this->view->get_temp_folder_protected( true ) );
		$this->assertStringContainsString( 'temporary directory is publicly accessible', $this->view->get_temp_folder_protected( false ) );
	}

	public function test_allow_url_fopen_success() {
		$this->setExpectedDeprecated( View_System_Report::class . '::get_allow_url_fopen' );

		$this->assertStringNotContainsString( 'is disabled', $this->view->get_allow_url_fopen( true ) );
		$this->assertStringContainsString( 'is disabled', $this->view->get_allow_url_fopen( false ) );
	}

	public function test_the_combined_deprecated_features_test_still_works() {
		$this->setExpectedDeprecated( View_System_Report::class . '::get_deprecated_features_test' );

		$this->assertSame( 'good', $this->view->get_deprecated_features_test( [] )['status'] );
	}

	public function test_the_per_group_debug_information_still_works() {
		$this->setExpectedDeprecated( View_System_Report::class . '::get_deprecated_debug_information' );

		$this->assertArrayHasKey( 'gravity-pdf-unsupported', $this->view->get_deprecated_debug_information( [] ) );
	}

	public function test_a_report_row_test_takes_the_rows_level_and_leaves_the_problem_to_its_title() {
		$test = [
			'good' => 'Fine',
			'bad'  => 'Broken',
		];

		$row = [
			'label'   => 'Check',
			'value'   => 'Off',
			'problem' => 'It is off.',
		];

		$pass        = $this->view->get_report_row_test( 'gravity_pdf_check', $test, $this->view->get_check( [ 'label' => 'Check', 'value' => 'On' ] ) );
		$critical    = $this->view->get_report_row_test( 'gravity_pdf_check', $test, $this->view->get_check( $row, 'Turn it on.' ) );
		$recommended = $this->view->get_report_row_test( 'gravity_pdf_check', $test, $this->view->get_check( $row, 'Turn it on.', true ) );

		$this->assertSame( [ 'good', 'Fine', '<p>Check: On</p>', '' ], [ $pass['status'], $pass['label'], $pass['description'], $pass['actions'] ] );
		$this->assertSame( [ 'critical', 'Broken', '<p>Turn it on.</p><p>Off</p>' ], [ $critical['status'], $critical['label'], $critical['description'] ] );
		$this->assertSame( [ 'recommended', 'Broken', '<p>Turn it on.</p><p>Off</p>' ], [ $recommended['status'], $recommended['label'], $recommended['description'] ] );
		$this->assertStringContainsString( 'page=gf_system_status', $critical['actions'] );
	}

	public function test_a_deprecated_group_test_lists_the_groups_rows_as_the_report_does() {
		$none = $this->view->get_deprecated_group_test( [ 'none' => $this->view->get_check( [ 'label' => 'Unsupported Features' ] ) ], Deprecation::GROUP_UNSUPPORTED );
		$used = $this->view->get_deprecated_group_test(
			[
				'legacy_templates' => $this->view->get_check(
					[
						'label' => 'Old PDF templates',
						'value' => 'my-template.php',
					],
					'Ask your developer to rebuild them.'
				),
			],
			Deprecation::GROUP_UNSUPPORTED
		);

		$unused = $this->view->get_deprecated_group_test( [ 'legacy_templates' => $this->view->get_check( [ 'label' => 'Old PDF templates' ], 'Delete them.', true ) ], Deprecation::GROUP_UNSUPPORTED );

		$this->assertSame( [ 'good', 'gravity_pdf_removed_features' ], [ $none['status'], $none['test'] ] );
		$this->assertSame( 'critical', $used['status'] );
		$this->assertSame( 'recommended', $unused['status'] );
		$this->assertStringEndsWith( '<p><strong>Old PDF templates</strong><br>Ask your developer to rebuild them.<br>my-template.php</p>', $used['description'] );
	}

	public function test_the_debug_information_marks_each_check_as_the_copied_report_does() {
		$report = [
			[
				'tables' => [
					[
						'items' => [
							[ 'label_export' => 'PDF Memory Limit', 'value_export' => '64MB', 'is_valid' => false ],
							[ 'label_export' => 'allow_url_fopen', 'value_export' => 'On', 'is_valid' => true ],
						],
					],
					[
						'items' => [
							[ 'label_export' => 'Entry View', 'value_export' => 'View (default)' ],
						],
					],
				],
			],
		];

		$this->assertSame(
			[
				'pdf_memory_limit' => [ 'label' => 'PDF Memory Limit', 'value' => '64MB ✘' ],
				'allow_url_fopen'  => [ 'label' => 'allow_url_fopen', 'value' => 'On ✔' ],
				'entry_view'       => [ 'label' => 'Entry View', 'value' => 'View (default)' ],
			],
			$this->view->get_report_debug_information( $report )['gravity-pdf']['fields']
		);
	}

	public function test_get_icon() {
		$this->setExpectedDeprecated( View_System_Report::class . '::get_icon' );

		$this->assertStringContainsString( 'yes', $this->view->get_icon( true ) );
		$this->assertStringContainsString( 'error', $this->view->get_icon( false ) );
	}

	public function test_maybe_get_active_icon() {
		$this->setExpectedDeprecated( View_System_Report::class . '::maybe_get_active_icon' );

		$this->assertStringContainsString( 'yes', $this->view->maybe_get_active_icon( true ) );
		$this->assertEmpty( $this->view->maybe_get_active_icon( false ) );
	}

	public function test_the_deprecated_folder_and_template_messages_still_render() {
		$this->setExpectedDeprecated( View_System_Report::class . '::get_folder_permissions' );
		$this->setExpectedDeprecated( View_System_Report::class . '::get_template_check_message' );
		$this->setExpectedDeprecated( View_System_Report::class . '::get_template_upgrade_message' );

		$this->assertStringContainsString( '<code>/srv/fonts/</code>', $this->view->get_folder_permissions( [ '/srv/fonts/' ] ) );
		$this->assertStringContainsString( 'zadani.php version 1.0 is out of date', $this->view->get_template_check_message( 'zadani.php', '1.0', '2.0' )['value_export'] );
		$this->assertStringContainsString( 'Learn how to update', $this->view->get_template_upgrade_message() );
	}

	public function test_a_critical_check_shows_the_fix_on_screen_only() {
		$row = $this->view->get_check( [ 'label' => 'Check' ], $this->view->get_fix( 'Fix it <now>.', 'https://example.com/?a=1&b=2', 'How' ) );

		$this->assertFalse( $row['is_valid'] );
		$this->assertSame( 'critical', $row['status'] );
		$this->assertSame( 'Fix it &lt;now&gt;. <a href="https://example.com/?a=1&#038;b=2" style="white-space: nowrap">How</a>', $row['validation_message'] );
		$this->assertSame( '', $row['validation_message_export'] );
	}

	public function test_a_failing_checks_value_moves_to_a_grey_line_under_its_fix() {
		$row = $this->view->get_check(
			[
				'value'        => '<code>/srv/tmp/</code><br>',
				'value_export' => 'Not writable: /srv/tmp/',
			],
			'Fix it.'
		);

		$this->assertSame( '', $row['value'] );
		$this->assertSame( 'Fix it.<br><span class="gfpdf-report-detail"><code>/srv/tmp/</code></span>', $row['validation_message'] );
		$this->assertSame( 'Not writable: /srv/tmp/', $row['value_export'] );
	}

	public function test_a_recommended_check_draws_its_own_icon_and_marks_the_copied_report() {
		$row = $this->view->get_check(
			[
				'value'        => '64MB',
				'value_export' => '64MB',
			],
			'Raise it.',
			true
		);

		$this->assertSame( 'recommended', $row['status'] );
		$this->assertArrayNotHasKey( 'is_valid', $row );
		$this->assertArrayNotHasKey( 'validation_message', $row );
		$this->assertStringStartsWith( '<span class="gfpdf-report-recommended"><span class="dashicons dashicons-warning" aria-hidden="true"></span>', $row['value'] );
		$this->assertStringEndsWith( 'Raise it.<br><span class="gfpdf-report-detail">64MB</span></span>', $row['value'] );
		$this->assertSame( '64MB ⚠', $row['value_export'] );
	}

	public function test_a_passing_check_has_no_fix() {
		$row = $this->view->get_check( [ 'value' => 'On' ] );

		$this->assertTrue( $row['is_valid'] );
		$this->assertSame( 'On', $row['value'] );
		$this->assertArrayNotHasKey( 'validation_message', $row );
		$this->assertArrayNotHasKey( 'status', $row );
	}

	public function test_a_rows_status_reads_its_verdict() {
		$this->assertSame( 'good', $this->view->get_row_status( [ 'is_valid' => true ] ) );
		$this->assertSame( 'critical', $this->view->get_row_status( [ 'is_valid' => false ] ) );
		$this->assertSame( 'recommended', $this->view->get_row_status( [ 'status' => 'recommended' ] ) );
		$this->assertSame( 'recommended', $this->view->get_row_status( [ 'value' => 'list.php' ] ) );
	}

	public function test_the_checks_title_counts_critical_issues_and_recommended_improvements() {
		$this->assertSame( 'Checks', $this->view->get_checks_title( 0, 0 ) );
		$this->assertSame( 'Checks: 1 critical issue', $this->view->get_checks_title( 1, 0 ) );
		$this->assertSame( 'Checks: 1 recommended improvement', $this->view->get_checks_title( 0, 1 ) );
		$this->assertSame( 'Checks: 2 critical issues, 3 recommended improvements', $this->view->get_checks_title( 2, 3 ) );
	}

	public function test_a_folded_titles_button_waits_for_the_script() {
		$this->assertSame( 'Technical details <button type="button" class="button-link gfpdf-report-fold" aria-expanded="true" hidden>Hide</button>', $this->view->get_folded_title( 'Technical details' ) );
		$this->assertStringContainsString( 'gfpdf-report-fold', $this->view->get_report_script() );
		$this->assertStringContainsString( 'table.gfpdf-report-folded tbody', $this->view->get_report_styles() );
	}

	public function test_an_add_ons_value_loses_its_own_icons_rules_and_paragraphs() {
		$value = '<mark class="error"><span class="dashicons dashicons-no"></span></mark> /gpdf-leo.php is out of date.<hr><p style="color: red">See the guide</p><br><br>';

		$this->assertSame( '/gpdf-leo.php is out of date.<br>See the guide', $this->view->get_tidy_value( $value ) );
	}

	public function test_a_failing_rows_fix_starts_a_line_of_its_own() {
		$rows = $this->view->get_failed_rows(
			[
				[ 'value' => '64MB', 'value_export' => '64MB', 'is_valid' => false, 'validation_message' => 'Fix it.' ],
				[ 'value' => 'list.php', 'is_valid' => false, 'validation_message' => 'Fix it.' ],
				[ 'value' => 'a.php<br>', 'is_valid' => false, 'validation_message' => 'Fix it.' ],
				[ 'value' => 'b.php<hr />', 'is_valid' => false, 'validation_message' => 'Fix it.' ],
				[ 'value' => 'c.php<p><a href="#">Guide</a></p>', 'is_valid' => false, 'validation_message' => 'Fix it.' ],
				[ 'value' => 'Off', 'is_valid' => false ],
				[ 'value' => 'On', 'is_valid' => true, 'validation_message' => 'Fix it.' ],
			]
		);

		$this->assertSame( [ '64MB<br>', 'list.php<br>', 'a.php<br>', 'b.php<hr />', 'c.php<p><a href="#">Guide</a></p>', 'Off', 'On' ], array_column( $rows, 'value' ) );
		$this->assertSame( [ '64MB', 'list.php' ], array_column( array_slice( $rows, 0, 2 ), 'value_export' ) );
		$this->assertArrayNotHasKey( 'value_export', $rows[2] );
	}

	public function test_get_code_lines() {
		$this->assertSame( '<code>a.ttf</code><br><code>&lt;b&gt;.ttf</code>', $this->view->get_code_lines( [ 'a.ttf', '<b>.ttf' ] ) );
	}
}
