<?php

declare( strict_types=1 );

use PHPUnit\Framework\TestCase;
use OnlineOptimisation\EmailEncoderBundle\Front\Shortcodes\EmailEncoderFormShortcode;

/**
 * CVE-2026-136207: stored XSS through the encoder form ([eeb_form], eeb_form() and the Tools tab).
 *
 * encoder-form.js found the form and its fields with document-wide selectors ($('.eeb-form'),
 * #eeb-display), so a fake form earlier in a post was used instead of the real one. A
 * Contributor could put an entity-encoded <img onerror> in a <textarea id="eeb-display">,
 * which KSES keeps, and on page load the script wrote the textarea's decoded value into the
 * page with .html().
 *
 * Now each form gets a random id, the script sets up only the forms whose ids the plugin
 * passes to it and finds the fields inside them, and the example link is built as DOM nodes
 * with the display text set as text.
 */
final class EncoderFormTest extends TestCase
{
    private const HANDLE = 'eeb-js-ajax-ef';

    /** The script the form loads, and its unused copy in assets/js/. */
    private const SCRIPTS = [
        'core/includes/assets/js/encoder-form.js',
        'assets/js/encoder-form.js',
    ];

    protected function setUp(): void
    {
        // Drop the form list that forms rendered by earlier tests added to the script.
        wp_deregister_script( self::HANDLE );
    }

    private function render(): string
    {
        return ( new EmailEncoderFormShortcode() )->handle();
    }

    private function form_id( string $form ): string
    {
        $this->assertSame( 1, preg_match( '/^<div class="eeb-form" id="(eeb-form-\d+-\d+)">/', $form, $m ), 'The form must start with its wrapper and random id' );

        return $m[1];
    }

    public function test_form_has_a_random_id(): void
    {
        $this->form_id( $this->render() );
    }

    public function test_each_form_gets_a_new_id(): void
    {
        $this->assertNotSame( $this->form_id( $this->render() ), $this->form_id( $this->render() ) );
    }

    public function test_field_ids_belong_to_the_form(): void
    {
        $form    = $this->render();
        $form_id = $this->form_id( $form );

        preg_match_all( '/\sid="([^"]*)"/', $form, $ids );
        preg_match_all( '/<label for="([^"]*)"/', $form, $labels );

        $this->assertCount( 5, $ids[1], 'The wrapper, the two inputs, the select and the textarea' );
        foreach ( $ids[1] as $id ) {
            $this->assertStringStartsWith( $form_id, $id );
        }

        $this->assertCount( 4, $labels[1] );
        foreach ( $labels[1] as $for ) {
            $this->assertContains( $for, $ids[1], 'Each label points at a field of its own form' );
        }
    }

    public function test_fixed_ids_are_gone(): void
    {
        $form = $this->render();

        foreach ( [ 'eeb-email', 'eeb-display', 'eeb-encode-method', 'eeb-ajax-encode', 'eeb-encoded-output' ] as $old_id ) {
            $this->assertStringNotContainsString( 'id="' . $old_id . '"', $form );
            $this->assertMatchesRegularExpression( '/class="[^"]*\b' . preg_quote( $old_id, '/' ) . '\b[^"]*"/', $form, 'The script finds the field by this class' );
        }
    }

    public function test_script_is_told_which_forms_to_set_up(): void
    {
        $first  = $this->form_id( $this->render() );
        $second = $this->form_id( $this->render() );

        $this->assertTrue( wp_script_is( self::HANDLE, 'enqueued' ) );

        $before = implode( "\n", (array) wp_scripts()->get_data( self::HANDLE, 'before' ) );

        $this->assertStringContainsString( 'window.eebEncoderForms.push( "' . $first . '" );', $before );
        $this->assertStringContainsString( 'window.eebEncoderForms.push( "' . $second . '" );', $before );
    }

    public function test_labels_are_escaped(): void
    {
        $translate = static function ( $translation, $text, $domain ) {
            if ( 'email-encoder-bundle' === $domain && in_array( $text, [ 'Email Address:', 'Encode (HTML)', 'Powered by free' ], true ) ) {
                return '<img src=x onerror=alert(1)>';
            }

            return $translation;
        };

        add_filter( 'gettext', $translate, 10, 3 );

        try {
            $form = $this->render();
        } finally {
            remove_filter( 'gettext', $translate, 10 );
        }

        $this->assertStringNotContainsString( '<img', $form );
        $this->assertSame( 3, substr_count( $form, '&lt;img src=x onerror=alert(1)&gt;' ) );
    }

    public function test_button_label_keeps_its_arrows(): void
    {
        $this->assertStringContainsString( 'value="Create Protected Mail Link &gt;&gt;"', $this->render() );
    }

    public function test_script_does_not_write_html(): void
    {
        foreach ( self::SCRIPTS as $file ) {
            $js = (string) file_get_contents( EEB_PLUGIN_DIR . $file );

            $this->assertDoesNotMatchRegularExpression(
                '/\.(html|append|prepend|before|after|replaceWith|wrap)\s*\(|innerHTML|outerHTML|insertAdjacentHTML|document\.write/',
                $js,
                $file . ' must build the example with DOM nodes and text'
            );
        }
    }

    public function test_script_only_looks_inside_the_forms(): void
    {
        foreach ( self::SCRIPTS as $file ) {
            $js = (string) file_get_contents( EEB_PLUGIN_DIR . $file );

            $this->assertStringNotContainsString( "$('.eeb-form')", $js, $file );
            $this->assertStringNotContainsString( "$( '.eeb-form' )", $js, $file );
            $this->assertStringNotContainsString( '#eeb-', $js, $file . ' must not look fields up by a fixed id' );
            $this->assertStringContainsString( 'window.eebEncoderForms', $js, $file );
        }
    }

    public function test_script_reads_the_response_as_text(): void
    {
        foreach ( self::SCRIPTS as $file ) {
            $js = (string) file_get_contents( EEB_PLUGIN_DIR . $file );

            $this->assertMatchesRegularExpression( "/\\$\\.post\\([\\s\\S]*?\\}, 'text' \\);/", $js, $file );
        }
    }

    public function test_both_copies_of_the_script_are_the_same(): void
    {
        $this->assertSame(
            file_get_contents( EEB_PLUGIN_DIR . self::SCRIPTS[0] ),
            file_get_contents( EEB_PLUGIN_DIR . self::SCRIPTS[1] )
        );
    }
}
