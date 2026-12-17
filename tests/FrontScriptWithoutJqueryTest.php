<?php

declare( strict_types=1 );

use PHPUnit\Framework\TestCase;
use OnlineOptimisation\EmailEncoderBundle\Front\FrontEnqueue;

/**
 * The front-end script (custom.js, handle eeb-js-frontend) must not need jQuery.
 *
 * It used jQuery only for the DOM-ready wrapper, delegated event handlers and a few
 * helpers, yet it made WordPress load jquery and jquery-migrate on every page where
 * "Automatic (with JavaScript)" protection is on. Where jQuery was missing (the
 * maintenance-mode integration prints the script on its own), it stopped at once and no
 * protected link or field worked. The script is now plain JavaScript and the handle has
 * no dependencies.
 */
final class FrontScriptWithoutJqueryTest extends TestCase
{
    private const OPTIONS = 'WP_Email_Encoder_Bundle_options';

    private const HANDLE = 'eeb-js-frontend';

    /** The copy FrontEnqueue loads, and the copy the maintenance-mode integration prints. */
    private const SCRIPTS = [
        'assets/js/custom.js',
        'core/includes/assets/js/custom.js',
    ];

    /** @var array<string, mixed> */
    private array $saved_options = [];

    protected function setUp(): void
    {
        $this->saved_options = (array) get_option( self::OPTIONS, [] );

        update_option( self::OPTIONS, array_merge( $this->saved_options, [ 'protect_using' => 'with_javascript' ] ) );
        EEB()->settings->reload_settings();

        wp_deregister_script( self::HANDLE );
    }

    protected function tearDown(): void
    {
        wp_dequeue_script( self::HANDLE );
        wp_deregister_script( self::HANDLE );

        update_option( self::OPTIONS, $this->saved_options );
        EEB()->settings->reload_settings();
    }

    public function test_frontend_script_has_no_jquery_dependency(): void
    {
        ( new FrontEnqueue() )->enqueue();

        $this->assertTrue( wp_script_is( self::HANDLE, 'registered' ), 'The script loads with the JavaScript method' );
        $this->assertSame( [], wp_scripts()->registered[ self::HANDLE ]->deps, 'The script must not pull in jQuery' );
    }

    public function test_frontend_script_copies_are_identical(): void
    {
        $this->assertFileEquals( EEB_PLUGIN_DIR . self::SCRIPTS[0], EEB_PLUGIN_DIR . self::SCRIPTS[1] );
    }

    public function test_frontend_script_does_not_use_jquery(): void
    {
        foreach ( self::SCRIPTS as $file ) {
            $js = (string) file_get_contents( EEB_PLUGIN_DIR . $file );

            $this->assertStringNotContainsString( 'jQuery', $js, $file );
            $this->assertDoesNotMatchRegularExpression( '/\$\s*\(/', $js, $file . ' must not call $()' );
        }
    }
}
