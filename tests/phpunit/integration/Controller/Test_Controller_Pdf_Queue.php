<?php

namespace GFPDF\Tests;

use Exception;
use GFPDF\Controller\Controller_Pdf_Queue;
use GFPDF\Helper\Helper_Abstract_Options;
use GFPDF\Helper\Helper_Pdf_Queue;
use GFPDF\Statics\Queue_Callbacks;
use GFPDF\Tests\Concerns\CreatesPdfHelper;
use GFPDF_Vendor\Monolog\Handler\TestHandler;
use GFPDF_Vendor\Monolog\Logger;
use WP_UnitTestCase;

/**
 *
 * @package     Gravity PDF
 * @copyright   Copyright (c) 2026, Blue Liquid Designs
 * @license     http://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       5.0
 */

/**
 * Test the model / controller for the Templates UI
 *
 * @since 5.0
 * @group queue
 */
class Test_Controller_Pdf_Queue extends WP_UnitTestCase {

	use CreatesPdfHelper;

	/**
	 * @var Controller_Pdf_Queue
	 * @since 5.0
	 */
	public $controller;

	/**
	 * @var Helper_Pdf_Queue
	 * @since 5.0
	 */
	public $queue;

	/**
	 * @var \GFPDF\Helper\Helper_Pdf_Queue
	 * @since 5.0
	 */
	public $queue_mock;

	/**
	 * The tasks the mocked queue last saved
	 *
	 * @var array
	 * @since 6.18.0
	 */
	public $saved_tasks = [];

	/**
	 * The WP Unit Test Set up function
	 *
	 * @since 5.0
	 */
	public function set_up() {
		global $gfpdf;

		/* run parent method */
		parent::set_up();

		/* Setup our test classes */
		$this->queue = new Helper_Pdf_Queue( $gfpdf->log );
		$model_pdf   = $gfpdf->singleton->get_class( 'Model_PDF' );

		$this->queue_mock = $this->getMockBuilder( '\GFPDF\Helper\Helper_Pdf_Queue' )
								 ->setConstructorArgs( [ $gfpdf->log ] )
								 ->onlyMethods( [ 'save', 'dispatch' ] )
								 ->getMock();

		$this->queue_mock->method( 'save' )
						 ->willReturnCallback(
							 function () {
								 $this->saved_tasks = $this->queue_mock->get_data();

								 return $this->queue_mock;
							 }
						 );

		$this->controller = new Controller_Pdf_Queue( $this->queue_mock, $model_pdf, $gfpdf->log, $gfpdf->gform );
	}

	/**
	 * Create our testing data
	 *
	 * @since 4.0
	 */
	private function create_form_and_entries() {
		global $gfpdf;

		$form  = $GLOBALS['GFPDF_Test']->form['all-form-fields'];
		$entry = $GLOBALS['GFPDF_Test']->entries['all-form-fields'][0];

		$gfpdf->data->form_settings                = [];
		$gfpdf->data->form_settings[ $form['id'] ] = $form['gfpdf_form_settings'];

		return [
			'form'  => $form,
			'entry' => $entry,
		];
	}

	/**
	 * Test our queue runs once when the function runs without any problems
	 *
	 * @since 5.0
	 */
	public function test_queue_tasks() {

		$mock = $this->getMockBuilder( 'stdClass' )
					 ->setMethods( [ 'callback' ] )
					 ->getMock();

		$mock->expects( $this->exactly( 1 ) )
			 ->method( 'callback' );

		$callback = [
			[
				'id'   => 'test',
				'func' => [ $mock, 'callback' ],
			],
		];

		while ( $callback !== false ) {
			$callback = $this->queue->task( $callback );
		}
	}

	/**
	 * Test our queue attempts to run up to two times when a function throws an exception
	 *
	 * @since 5.0
	 */
	public function test_failed_queue_tasks() {
		$mock = $this->getMockBuilder( 'stdClass' )
					 ->addMethods( [ 'callback' ] )
					 ->getMock();

		$mock->expects( $this->exactly( 2 ) )
			 ->method( 'callback' )
			 ->will( $this->throwException( new Exception ) );

		$callback = [
			[
				'id'   => 'test',
				'func' => [ $mock, 'callback' ],
			],
		];

		while ( $callback !== false ) {
			$callback = $this->queue->task( $callback );
		}
	}

	/**
	 * A broken queue item is logged by task ID, never with its callbacks or their arguments
	 *
	 * @since 6.19.0
	 */
	public function test_broken_queue_items_log_task_ids() {
		$handler = new TestHandler();
		$queue   = new Helper_Pdf_Queue( new Logger( 'test', [ $handler ] ) );
		$next    = [
			'id'   => 'next',
			'func' => '__return_true',
			'args' => [ [ 'entry' => [ 'id' => 1 ] ] ],
		];

		$this->assertFalse( $queue->task( [ [ 'func' => '__return_true' ], $next ] ) );
		$this->assertFalse( $queue->task( [ [ 'id' => 'broken', 'func' => 'gfpdf_missing_function' ], $next ] ) );

		$contexts = array_column( $handler->getRecords(), 'context', 'message' );
		$this->assertSame( [ 'tasks' => [ 'next' ] ], $contexts['PDF queue ran with invalid queue item'] );
		$this->assertSame( [ 'task' => 'broken', 'tasks' => [ 'next' ] ], $contexts['PDF queue ran with invalid callback'] );
	}

	/**
	 * Test our callback is passed the correct arguments
	 *
	 * @since 5.0
	 */
	public function test_arguments_queue_tasks() {
		$mock = $this->getMockBuilder( 'stdClass' )
					 ->setMethods( [ 'callback' ] )
					 ->getMock();

		$mock->expects( $this->once() )
			 ->method( 'callback' )
			 ->with( 'item1', true, [ 1, 2, 3 ] );

		$callback = [
			[
				'id'   => 'test',
				'func' => [ $mock, 'callback' ],
				'args' => [ 'item1', true, [ 1, 2, 3 ] ],
			],
		];

		while ( $callback !== false ) {
			$callback = $this->queue->task( $callback );
		}
	}

	/**
	 * Ensure we disable the standard form submission notifications when a PDF is being attached
	 *
	 * @since 5.0
	 */
	public function test_maybe_disable_notifications() {
		$results = $this->create_form_and_entries();
		$entry   = $results['entry'];
		$form    = $results['form'];

		$this->assertFalse( $this->controller->maybe_disable_submission_notifications( false, [], $form, $entry ) );
		$this->assertFalse( $this->controller->maybe_disable_submission_notifications( false, [ 'event' => 'paid' ], $form, $entry ) );
		$this->assertFalse(
			$this->controller->maybe_disable_submission_notifications(
				false,
				[
					'id'    => '',
					'event' => 'form_submission',
				],
				$form,
				$entry
			)
		);

		/* Test we skip inactive notifications */
		$this->assertFalse(
			$this->controller->maybe_disable_submission_notifications(
				false,
				$form['notifications']['54bca349732b8'],
				$form,
				$entry
			)
		);

		$form['notifications']['54bca349732b8']['isActive'] = true;

		$this->assertTrue(
			$this->controller->maybe_disable_submission_notifications(
				false,
				$form['notifications']['54bca349732b8'],
				$form,
				$entry
			)
		);

		/* Test we skip notifications that do not pass conditional logic */
		$form['notifications']['54bca349732b8']['conditionalLogic'] = [
			'logicType' => 'any',
			'rules'     => [
				[
					'fieldId'  => 1,
					'operator' => 'isnot',
					'value'    => 'My Single Line Response',
				],
			],
		];

		$this->assertFalse(
			$this->controller->maybe_disable_submission_notifications(
				false,
				$form['notifications']['54bca349732b8'],
				$form,
				$entry
			)
		);

		$form['notifications']['54bca349732b8']['conditionalLogic']['rules'][0]['operator'] = 'is';

		$this->assertTrue(
			$this->controller->maybe_disable_submission_notifications(
				false,
				$form['notifications']['54bca349732b8'],
				$form,
				$entry
			)
		);

		/* Check the notification is skipped if Gravity Forms Async notifications enabled */
		add_filter( 'gform_is_asynchronous_notifications_enabled', '__return_true' );

		$this->assertFalse(
			$this->controller->maybe_disable_submission_notifications(
				false,
				[
					'id'    => '',
					'event' => 'form_submission',
				],
				$form,
				$entry
			)
		);
		$this->assertFalse(
			$this->controller->maybe_disable_submission_notifications(
				false,
				$form['notifications']['54bca349732b8'],
				$form,
				$entry
			)
		);

	}

	/**
	 * @since 6.18.0
	 */
	public function test_dispatch_queue_empties_the_queue() {
		$this->queue_mock->push_to_queue( [ 'task' ] );
		$this->controller->dispatch_queue();

		$this->assertSame( [], $this->queue_mock->get_data() );
	}

	/**
	 * Test the form submission queue works as expected
	 *
	 * @since 5.0
	 */
	public function test_queue_async_form_submission_tasks() {
		$results                             = $this->create_form_and_entries();
		$form                                = $results['form'];
		$entry = $results['entry'];
		$form['notifications']['1254123223'] = $form['notifications']['54bca349732b8'];
		$form['notifications']['54bca349732b8']['isActive'] = true;

		/* Queue multiple entry notifications */
		foreach ( $form['notifications'] as $notification ) {
			$this->controller->maybe_disable_submission_notifications( false, $notification, $form, $entry );
		}
		$this->controller->queue_async_form_submission_tasks( $entry, $form );

		$queue = $this->queue_mock->get_data();

		$this->assertCount( 5, $queue );

		$this->assertStringContainsString( 'create-pdf-1-1', $queue[0][0]['id'] );
		$this->assertStringContainsString( 'create-pdf-1-1', $queue[1][0]['id'] );
		$this->assertStringContainsString( 'send-notification-1-1', $queue[2][0]['id'] );
		$this->assertStringContainsString( 'send-notification-1-1', $queue[3][0]['id'] );
		$this->assertStringContainsString( 'cleanup-pdf-1-1', $queue[4][0]['id'] );
	}

	/**
	 * Test the resend notification queue works as expected
	 *
	 * @since 5.0
	 */
	public function test_queue_async_resend_notification_tasks() {
		$results = $this->create_form_and_entries();
		$form    = $results['form'];
		$form['notifications']['54bca349732b8']['isActive'] = true;

		foreach( $GLOBALS['GFPDF_Test']->entries['all-form-fields'] as $entry ) {
			foreach ( $form['notifications'] as $notification ) {
				$this->controller->maybe_disable_submission_notifications( false, $notification, $form, $entry );
			}
		}

		$this->controller->queue_dispatch_resend_notification_tasks();

		$queue = $this->saved_tasks;

		$this->assertCount( 28, $queue );

		$this->assertStringContainsString( 'create-pdf-1-1', $queue[0][0]['id'] );
		$this->assertStringContainsString( 'create-pdf-1-1', $queue[1][0]['id'] );
		$this->assertStringContainsString( 'send-notification-1-1', $queue[2][0]['id'] );
		$this->assertStringContainsString( 'cleanup-pdf-1-1', $queue[3][0]['id'] );

		$this->assertStringContainsString( 'create-pdf-1-7', $queue[24][0]['id'] );
		$this->assertStringContainsString( 'create-pdf-1-7', $queue[25][0]['id'] );
		$this->assertStringContainsString( 'send-notification-1-7', $queue[26][0]['id'] );
		$this->assertStringContainsString( 'cleanup-pdf-1-7', $queue[27][0]['id'] );
	}

	/**
	 * Test our queue dispatch runs only when the queue has data
	 *
	 * @since 5.0
	 */
	public function test_queue_dispatch_resend_notification_tasks() {
		$spy = $this->any();
		$this->queue_mock->expects( $spy )
						 ->method( 'dispatch' )
						 ->willReturn( $this->queue_mock );

		$this->controller->queue_dispatch_resend_notification_tasks();

		$this->assertSame( 0, $spy->getInvocationCount() );

		$this->queue_mock->push_to_queue( 'item' );
		$this->controller->queue_dispatch_resend_notification_tasks();

		$this->assertSame( 1, $spy->getInvocationCount() );
	}

	/**
	 * Test PDFs are cleaned up correctly
	 *
	 * @since 5.0
	 */
	public function test_cleanup_pdfs() {
		global $gfpdf;

		$results = $this->create_form_and_entries();
		$entry   = $results['entry'];
		$form    = $results['form'];

		$path = $this->get_pdf_helper( $entry, $form['gfpdf_form_settings']['556690c67856b'] )->get_path();
		wp_mkdir_p( $path );
		$test_file = $path . 'file';
		touch( $test_file );
		$this->assertFileExists( $test_file );

		Queue_Callbacks::cleanup_pdfs( $form['id'], $entry['id'] );

		$this->assertFileDoesNotExist( $test_file );
		$this->assertFileDoesNotExist( $path );
	}

	/**
	 * Verify any scheduled queues are cleaned up when the queue setting is toggled
	 *
	 * @since 6.12.6
	 */
	public function test_queue_cleanup() {
		global $gfpdf, $wp_settings_errors;

		/* setup page */
		$_POST['option_page'] = 'gfpdf_settings';
		$_POST['_wp_http_referer'] = '/';

		$queue = new Helper_Pdf_Queue( $gfpdf->log );

		/** @var Helper_Abstract_Options $options */
		$options = $gfpdf->options;
		$options->update_option( 'background_processing', 'Yes' );

		/* Create queue and verify  */
		$queue->push_to_queue( 'item1' )->save();
		$queue->push_to_queue( 'item2' )->save();

		$this->assertCount( 2, $queue->get_batches() );

		/* Toggle the settings and verify */
		$options->update_settings( [ 'background_processing' => 'No' ] );

		$this->assertCount( 0, $queue->get_batches() );

		/* Add new queue items, update the settings without toggling and verify the queue remains */
		$queue->push_to_queue( 'item1' )->save();
		$queue->push_to_queue( 'item2' )->save();

		$this->assertCount( 2, $queue->get_batches() );

		$options->update_settings( [ 'background_processing' => 'No' ] );
		$this->assertCount( 2, $queue->get_batches() );

		/* A toggle in a save that fails validation isn't saved, so the queue remains */
		add_settings_error( 'gfpdf-notices', 'invalid', 'Invalid' );
		$options->update_settings( [ 'background_processing' => 'Yes' ] );
		$wp_settings_errors = [];

		$this->assertSame( 'No', get_option( 'gfpdf_settings' )['background_processing'] );
		$this->assertCount( 2, $queue->get_batches() );
	}
}
