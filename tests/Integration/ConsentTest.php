<?php
/**
 * External requests need the site owner's opt-in.
 *
 * @package LinkKeeper
 */

namespace LinkKeeper\Tests\Integration;

use LinkKeeper\Admin\Admin;
use LinkKeeper\Checking\HttpChecker;
use LinkKeeper\Checking\LinkStatus;
use LinkKeeper\Plugin;
use LinkKeeper\Repository\LinkRepository;
use LinkKeeper\Settings\Options;
use LinkKeeper\Tests\TestCase;

/**
 * @covers \LinkKeeper\Checking\LinkChecker
 * @covers \LinkKeeper\Checking\HttpChecker
 * @covers \LinkKeeper\Settings\Options
 * @covers \LinkKeeper\Admin\Admin
 */
final class ConsentTest extends TestCase {

	public function set_up(): void {
		parent::set_up();
		$this->set_permalink_structure( '/%postname%/' );
		// Back to a fresh install: no opt-in yet.
		delete_option( Options::OPTION );
		Options::install();
		( new Options() )->update( array( 'request_pause' => 0 ) );
	}

	public function test_external_requests_are_off_by_default(): void {
		$defaults = Options::defaults();
		$this->assertFalse( $defaults['external_checks'] );
		$this->assertFalse( $defaults['youtube_oembed'] );
	}

	public function test_no_external_request_without_opt_in(): void {
		$target = self::factory()->post->create( array( 'post_title' => 'Target' ) );
		self::factory()->post->create( array( 'post_content' => '<a href="https://other.example/page">x</a> <a href="' . get_permalink( $target ) . '">y</a>' ) );
		$this->run_queue();

		$links = new LinkRepository();
		$this->assertSame( array(), $this->http_log, 'Nothing may be requested before the opt-in.' );
		$this->assertSame( LinkStatus::PENDING, $links->find_by_url( 'https://other.example/page' )['status'] );
		$this->assertSame( LinkStatus::OK, $links->find_by_url( get_permalink( $target ) )['status'], 'Internal links are still checked locally.' );
		$this->assertFalse( Plugin::instance()->scheduler->has_backlog(), 'Waiting external links are no backlog while checks are off.' );
	}

	public function test_opt_in_starts_external_checks(): void {
		self::factory()->post->create( array( 'post_content' => '<a href="https://other.example/page">x</a>' ) );
		$this->run_queue();
		$this->assertSame( array(), $this->http_log );

		Plugin::instance()->options->update( array( 'external_checks' => true ) );
		$this->run_queue();

		$this->assertSame( 'https://other.example/page', $this->http_log[0][1] );
		$this->assertSame( LinkStatus::OK, ( new LinkRepository() )->find_by_url( 'https://other.example/page' )['status'] );
	}

	public function test_manual_recheck_respects_the_opt_in(): void {
		self::factory()->post->create( array( 'post_content' => '<a href="https://other.example/page">x</a>' ) );
		$this->run_queue();
		$row = ( new LinkRepository() )->find_by_url( 'https://other.example/page' );

		Plugin::instance()->checker->check_ids( array( (int) $row['id'] ), microtime( true ) + 10 );
		$this->assertSame( array(), $this->http_log );
	}

	public function test_youtube_oembed_needs_its_own_opt_in(): void {
		$video = 'https://www.youtube.com/watch?v=abcdefghijk';
		$this->assertSame( $video, HttpChecker::check_target( $video ) );
		$this->assertSame( $video, HttpChecker::check_target( $video, false ) );
		$this->assertStringStartsWith( 'https://www.youtube.com/oembed?', HttpChecker::check_target( $video, true ) );

		Plugin::instance()->options->update( array( 'external_checks' => true ) );
		self::factory()->post->create( array( 'post_content' => '<a href="' . $video . '">v</a>' ) );
		$this->run_queue();
		foreach ( $this->http_log as $request ) {
			$this->assertStringNotContainsString( '/oembed', $request[1] );
		}
	}

	public function test_notice_on_plugin_pages_until_opt_in(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'toplevel_page_calmora-link-audit' );
		$admin = new Admin( Plugin::instance() );
		$admin->menu();

		ob_start();
		$admin->consent_notice();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( Admin::ACTION_CONSENT, $html );
		$this->assertStringContainsString( '_wpnonce', $html );

		Plugin::instance()->options->update( array( 'external_checks' => true ) );
		ob_start();
		$admin->consent_notice();
		$this->assertSame( '', (string) ob_get_clean() );
	}

	public function test_notice_not_on_other_screens(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'dashboard' );
		$admin = new Admin( Plugin::instance() );
		$admin->menu();
		ob_start();
		$admin->consent_notice();
		$this->assertSame( '', (string) ob_get_clean() );
	}
}
