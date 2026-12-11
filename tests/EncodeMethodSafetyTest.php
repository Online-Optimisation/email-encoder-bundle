<?php

declare( strict_types=1 );

use PHPUnit\Framework\TestCase;
use OnlineOptimisation\EmailEncoderBundle\Front\Shortcodes\MailtoShortcode;
use OnlineOptimisation\EmailEncoderBundle\Front\Shortcodes\ProtectContentShortcode;
use OnlineOptimisation\EmailEncoderBundle\Functions;
use OnlineOptimisation\EmailEncoderBundle\Validate\Encoding;

/**
 * The "Encode (HTML)" method ran antispambot() over HTML, markup included.
 *
 * antispambot() turns a random half of the characters into entities. When it hits the
 * opening quote of an attribute value, the value ends at the next space and the rest of
 * it is read as new attributes: <img alt='x onerror=alert(1) y' src=z> (which KSES
 * allows in [eeb_mailto display] and [eeb_protect_content]) could gain a live onerror.
 * Now only the text between tags is obfuscated, and tags are copied as KSES left them.
 */
final class EncodeMethodSafetyTest extends TestCase
{
    private const OPTIONS = 'WP_Email_Encoder_Bundle_options';

    /** KSES keeps this: the handler is only text inside a quoted alt. */
    private const IMG = "<img alt='x onerror=alert(1) y' src='z.png'>";

    private Encoding $encoding;

    /** @var array<string, mixed> */
    private array $saved_options = [];

    protected function setUp(): void
    {
        $this->encoding      = new Encoding();
        $this->saved_options = (array) get_option( self::OPTIONS, [] );
    }

    protected function tearDown(): void
    {
        update_option( self::OPTIONS, $this->saved_options );
        EEB()->settings->reload_settings();
    }

    // =========================================================
    // Encoding::obfuscate_html()
    // =========================================================

    public function test_markup_is_copied_unchanged(): void
    {
        $html = wp_kses( str_repeat( self::IMG . ' <strong>Call us</strong> ', 30 ), EEB()->settings->get_safe_html_attr() );

        preg_match_all( '/<[^>]*>/', $html, $tags );
        preg_match_all( '/<[^>]*>/', $this->encoding->obfuscate_html( $html ), $out_tags );

        $this->assertNotEmpty( $tags[0] );
        $this->assertSame( $tags[0], $out_tags[0], 'Tags must come out exactly as they went in' );
    }

    public function test_text_is_obfuscated(): void
    {
        $out = $this->encoding->obfuscate_html( '<strong>Mail</strong> a@b.co' );

        $this->assertStringContainsString( '<strong>', $out );
        $this->assertStringNotContainsString( 'a@b.co', $out );
        $this->assertSame( 'Mail a@b.co', html_entity_decode( wp_strip_all_tags( $out ), ENT_QUOTES, 'UTF-8' ) );
    }

    public function test_stray_angle_brackets_in_text_are_escaped(): void
    {
        $out = $this->encoding->obfuscate_html( '1 < 2 and 3 > 2 <' );

        $this->assertStringNotContainsString( '<', $out );
        $this->assertStringNotContainsString( '>', $out );
    }

    public function test_comments_scripts_and_styles_are_left_alone(): void
    {
        $html = '<!-- a@b.co --><script>var a = "x";</script><style>p { color: red; }</style>';

        $this->assertSame( $html, $this->encoding->obfuscate_html( $html ) );
    }

    // =========================================================
    // The Encode (HTML) method: shortcodes and template tags
    // =========================================================

    public function test_mailto_shortcode_display_cannot_gain_handlers(): void
    {
        $shortcode = new MailtoShortcode();
        $img       = wp_kses( self::IMG, EEB()->settings->get_safe_html_attr() );

        for ( $i = 0; $i < 30; $i++ ) {
            $html = $shortcode->handle( [
                'email'   => 'a@b.co',
                'method'  => 'encode',
                'display' => str_repeat( self::IMG, 5 ),
            ] );

            $this->assertNoEventHandlers( $html );
            $this->assertSame( 5, substr_count( $html, $img ), 'The images must be kept exactly as KSES left them' );
        }
    }

    public function test_protect_content_shortcode_cannot_gain_handlers(): void
    {
        $shortcode = new ProtectContentShortcode();

        for ( $i = 0; $i < 30; $i++ ) {
            $this->assertNoEventHandlers( $shortcode->handle( [ 'method' => 'encode' ], str_repeat( self::IMG, 5 ) ) );
        }
    }

    public function test_template_functions_cannot_gain_handlers(): void
    {
        $functions = new Functions();

        for ( $i = 0; $i < 30; $i++ ) {
            $this->assertNoEventHandlers( $functions->eeb_protect_content( str_repeat( self::IMG, 5 ), 'encode' ) );
            $this->assertNoEventHandlers( $functions->eeb_mailto( 'a@b.co', 'Mail us', '', 'encode' ) );
        }
    }

    public function test_encode_method_href_is_escaped(): void
    {
        $html = ( new MailtoShortcode() )->handle( [ 'email' => "o'brien@example.com", 'method' => 'encode' ] );

        $anchor = $this->dom( $html )->getElementsByTagName( 'a' )->item( 0 );
        $this->assertInstanceOf( \DOMElement::class, $anchor );
        $this->assertSame( "mailto:o'brien@example.com", $anchor->getAttribute( 'href' ) );
    }

    // =========================================================
    // CSS method: the text is entity-decoded, so it can hold a raw "<"
    // =========================================================

    public function test_css_method_escapes_decoded_angle_brackets(): void
    {
        for ( $i = 0; $i < 30; $i++ ) {
            $out = $this->encoding->encode_email_css( '&lt;img src=x onerror=alert(1)&gt;' );

            $this->assertStringNotContainsString( '<', (string) preg_replace( '#</?span\b[^>]*>#', '', $out ) );
            $this->assertSame( 0, $this->dom( $out )->getElementsByTagName( 'img' )->length );
        }
    }

    // =========================================================
    // Protection text: it replaces emails inside attribute values too
    // =========================================================

    public function test_protection_text_is_printed_as_text(): void
    {
        update_option( self::OPTIONS, array_merge( $this->saved_options, [ 'protection_text' => 'x" onmouseover="alert(1)' ] ) );
        EEB()->settings->reload_settings();

        $html = EEB()->validate->filters->filter_plain_emails( '<img alt="Mail a@b.co" src="z.png">' );

        $img = $this->dom( $html )->getElementsByTagName( 'img' )->item( 0 );
        $this->assertInstanceOf( \DOMElement::class, $img );
        $this->assertFalse( $img->hasAttribute( 'onmouseover' ) );
        $this->assertSame( 'Mail x" onmouseover="alert(1)', $img->getAttribute( 'alt' ) );
    }

    // =========================================================
    // Helpers
    // =========================================================

    private function assertNoEventHandlers( string $html ): void
    {
        foreach ( $this->dom( $html )->getElementsByTagName( '*' ) as $element ) {
            foreach ( $element->attributes as $attr ) {
                $this->assertStringStartsNotWith( 'on', strtolower( $attr->name ), 'Event handler attribute "' . $attr->name . '" in output' );
            }
        }
    }

    private function dom( string $html ): \DOMDocument
    {
        $dom = new \DOMDocument();
        libxml_use_internal_errors( true );
        $dom->loadHTML( '<?xml encoding="UTF-8"><div>' . $html . '</div>' );
        libxml_clear_errors();

        return $dom;
    }
}
