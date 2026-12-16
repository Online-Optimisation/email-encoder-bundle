<?php

declare( strict_types=1 );

use PHPUnit\Framework\TestCase;
use Legacy\EmailEncoderBundle\Email_Encoder_Settings;
use OnlineOptimisation\EmailEncoderBundle\Front\DisplayEmailImage;

/**
 * The email image URL (?eeb_mail=...&eeb_hash=...) with image conversion off, reported on the
 * WordPress.org forum.
 *
 * The secret that signs image URLs is only loaded on init while plain emails are converted to
 * images, and the typed property that holds it had no default. With that option off, any
 * front-end request with eeb_mail and eeb_hash read the unset property and ended in a fatal
 * error ("must not be accessed before initialization"), for example an image URL issued while
 * the option was still on.
 *
 * Now the image endpoint ignores these parameters while image conversion is off, so the request
 * loads the normal page, and the secret defaults to an empty string, which never signs a URL.
 */
final class EmailImageEndpointTest extends TestCase
{
    private const OPTIONS = 'WP_Email_Encoder_Bundle_options';

    private Email_Encoder_Settings $original_settings;

    private Email_Encoder_Settings $settings;

    /** @var mixed */
    private $saved_options;

    /** @var array<string, mixed> */
    private array $saved_get;

    private Closure $die_handler;

    protected function setUp(): void
    {
        $this->saved_options = get_option( self::OPTIONS );
        $this->saved_get     = $_GET;

        // A fresh instance, as on a new request: nothing is loaded until init runs.
        $this->original_settings = EEB()->settings;
        $this->settings          = new Email_Encoder_Settings();
        EEB()->settings          = $this->settings;

        // wp_die() would end the test run: throw its message instead.
        $this->die_handler = static function (): Closure {
            return static function ( $message ): void {
                throw new RuntimeException( is_string( $message ) ? $message : 'wp_die' );
            };
        };
        add_filter( 'wp_die_handler', $this->die_handler );

        // The hash is always wrong, so the PNG output and its exit are never reached.
        $_GET['eeb_mail'] = base64_encode( 'test@example.com' );
        $_GET['eeb_hash'] = 'x';
    }

    protected function tearDown(): void
    {
        $_GET = $this->saved_get;
        remove_filter( 'wp_die_handler', $this->die_handler );

        remove_action( 'init', [ $this->settings, 'load_values' ], 1 );
        remove_action( 'init', [ $this->settings, 'load_settings' ] );
        remove_action( 'init', [ $this->settings, 'load_version' ] );
        remove_action( 'init', [ $this->settings, 'load_email_image_secret' ] );
        EEB()->settings = $this->original_settings;

        if ( $this->saved_options === false ) {
            delete_option( self::OPTIONS );
        } else {
            update_option( self::OPTIONS, $this->saved_options );
        }
    }

    /**
     * The fresh settings instance reads the option on first use, so call this before that.
     */
    private function set_image_mode( bool $on ): void
    {
        $options = get_option( self::OPTIONS, [] );
        if ( ! is_array( $options ) ) {
            $options = [];
        }

        $options['convert_plain_to_image'] = $on ? 1 : 0;
        update_option( self::OPTIONS, $options );
    }

    public function test_image_secret_is_empty_when_image_mode_is_off(): void
    {
        $this->set_image_mode( false );
        $this->settings->load_email_image_secret();

        $this->assertSame( '', $this->settings->get_email_image_secret() );
    }

    public function test_version_is_readable_before_it_is_loaded(): void
    {
        $this->assertIsString( $this->settings->get_version() );
    }

    public function test_image_url_is_ignored_when_image_mode_is_off(): void
    {
        $this->set_image_mode( false );
        $this->settings->load_email_image_secret();
        $secret_key    = $this->settings->get_image_secret_key();
        $secret_before = get_option( $secret_key );

        ob_start();
        try {
            ( new DisplayEmailImage() )->display_email_image();
        } finally {
            $output = (string) ob_get_clean();
        }

        $this->assertSame( '', $output, 'The request goes on to the normal page' );
        $this->assertSame( $secret_before, get_option( $secret_key ), 'No signing secret is made or changed' );
    }

    public function test_image_url_is_rejected_when_no_secret_is_loaded(): void
    {
        if ( ! function_exists( 'imagefontwidth' ) ) {
            $this->markTestSkipped( 'The email image needs the GD extension.' );
        }

        $this->set_image_mode( true );

        $this->expectException( RuntimeException::class );
        $this->expectExceptionMessage( esc_html__( 'Your signture is invalid.', 'email-encoder-bundle' ) );

        ( new DisplayEmailImage() )->display_email_image();
    }
}
