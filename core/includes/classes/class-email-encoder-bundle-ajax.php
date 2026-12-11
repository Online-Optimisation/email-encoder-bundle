<?php

namespace Legacy\EmailEncoderBundle;

if ( ! defined( 'ABSPATH' ) ) exit;

use OnlineOptimisation\EmailEncoderBundle\Traits\PluginHelper;

class Email_Encoder_Ajax{

    use PluginHelper;

    public function boot(): void {
	    add_action( 'init', [ $this, 'register_hooks' ] );
    }

    public function register_hooks(): void
    {
        $EEB  = Email_Encoder::instance();
        $page = $EEB->settings->get_page_name();

        // Only checks which AJAX action is running; handle() verifies the nonce.
        // phpcs:disable WordPress.Security.NonceVerification.Missing
        $is_target_admin_page = $EEB->helpers->is_page( $page )
            || ( wp_doing_ajax() && isset( $_POST['action'] ) && is_string( $_POST['action'] ) && sanitize_key( wp_unslash( $_POST['action'] ) ) === 'eeb_get_email_form_output' )
        ;
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        if ( $is_target_admin_page ) {
            add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_scripts' ] );
            add_action( 'wp_ajax_eeb_get_email_form_output', [ $this, 'handle' ] );
        }

        // The [eeb_form] shortcode and eeb_form() template tag are always
        // available on the frontend; the public AJAX endpoint always
        // listens. The form JS is enqueued lazily by EncoderForm itself
        // when the form actually renders — covers shortcodes in widgets,
        // FSE blocks, theme files, and template-tag calls without
        // scanning post_content site-wide.
        add_action( 'wp_ajax_nopriv_eeb_get_email_form_output', [ $this, 'handle' ] );
    }


    public function enqueue_scripts(): void
    {
        $file = EEB_PLUGIN_DIR . 'core/includes/assets/js/encoder-form.js';
        $ver  = file_exists( $file ) ? filemtime( $file ) : false;

        wp_enqueue_script(
            'eeb-js-ajax-ef',
            EEB_PLUGIN_URL . 'core/includes/assets/js/encoder-form.js',
            [ 'jquery' ],
            (string) $ver,
            true
        );

        wp_localize_script( 'eeb-js-ajax-ef', 'eeb_ef', [
            'ajaxurl'  => admin_url( 'admin-ajax.php' ),
            'security' => wp_create_nonce( 'eeb_form' )
        ] );
    }


    public function handle(): void
    {
        check_ajax_referer( 'eeb_form', 'eebsec' );

        $email   = isset( $_POST['eebEmail'] ) && is_string( $_POST['eebEmail'] ) ? sanitize_email( wp_unslash( $_POST['eebEmail'] ) ) : '';
        $method  = isset( $_POST['eebMethod'] ) && is_string( $_POST['eebMethod'] ) ? sanitize_text_field( wp_unslash( $_POST['eebMethod'] ) ) : '';
        $display = isset( $_POST['eebDisplay'] ) && is_string( $_POST['eebDisplay'] ) ? wp_kses_post( wp_unslash( $_POST['eebDisplay'] ) ) : '';
        $display = $display ?: $email;

        $class     = esc_attr( $this->getSetting( 'class_name', true ) );
        $protect   = (string) $this->getSetting( 'protection_text', true );
        $link      = '<a href="mailto:' . esc_attr( $email ) . '" class="' . $class . '">' . $display . '</a>';

        switch ( $method ) {
            case 'rot13':
                $link = $this->encodeAscii($link, $protect);
                break;

            case 'escape':
                $link = $this->encodeEscape($link, $protect);
                break;

            default:
                // $display is HTML: obfuscate its text only (see Encoding::obfuscate_html()).
                $link = '<a href="mailto:' . esc_attr( antispambot( $email ) ) . '" class="' . $class . '">' . $this->validate()->encoding->obfuscate_html( $display ) . '</a>';
        }

        # @TODO: Proper way to do this
        // wp_send_json_success( apply_filters('eeb/ajax/encoder_form_response', $link) );

        // The response is code for the visitor to copy (encoder-form.js puts it in a textarea),
        // not a page: send it as plain text so a browser never renders it as HTML.
        header( 'Content-Type: text/plain; charset=' . get_option( 'blog_charset' ) );

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain-text response (see the header above): it is the encoded link code shown in the form's textarea; escaping it would change the code.
        echo apply_filters('eeb/ajax/encoder_form_response', $link);
        exit;
    }

}
