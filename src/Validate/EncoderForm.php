<?php

namespace OnlineOptimisation\EmailEncoderBundle\Validate;

use OnlineOptimisation\EmailEncoderBundle\Traits\PluginHelper;

class EncoderForm
{
    use PluginHelper;

    public function boot(): void
    {
    }


    /**
     * ######################
     * ###
     * #### ENCODER FORM
     * ###
     * ######################
     */

    /**
     * Get the encoder form (to use as a demo, like on the options page)
     * @return string
     */
    public function get_encoder_form()
    {
        // A new random id for each form. encoder-form.js sets up only the forms whose ids
        // enqueue_form_script() passes to it, and finds their fields inside them. Post
        // content can copy the form's classes or ids, but not this id, so the script
        // never reads or writes markup outside the forms the plugin rendered.
        $form_id = 'eeb-form-' . wp_rand() . '-' . wp_rand();
        $ids     = [
            'email'   => $form_id . '-email',
            'display' => $form_id . '-display',
            'method'  => $form_id . '-method',
            'output'  => $form_id . '-output',
        ];

        $powered_by = '<p class="powered-by">' . esc_html__( 'Powered by free', 'email-encoder-bundle' ) . ' <a rel="external" href="https://wordpress.org/plugins/email-encoder-bundle/">Email Encoder</a></p>';

        $smethods = array(
            'rot13' => __( 'Rot13 (Javascript)', 'email-encoder-bundle' ),
            'escape' => __( 'Escape (Javascript)', 'email-encoder-bundle' ),
            'encode' => __( 'Encode (HTML)', 'email-encoder-bundle' ),
        );
        $method_options = '';
        $selected = false;
        foreach ( $smethods as $method_name => $name ) {
            $method_options .= '<option value="' . esc_attr( $method_name ) . '"' . ( ($selected === false ) ? ' selected="selected"' : '') . '>' . esc_html( $name ) . '</option>';
            $selected = true;
        }

        $labels = array(
            'email' => __( 'Email Address:', 'email-encoder-bundle' ),
            'display' => __( 'Display Text:', 'email-encoder-bundle' ),
            'mailto' => __( 'Mailto Link:', 'email-encoder-bundle' ),
            'method' => __( 'Encoding Method:', 'email-encoder-bundle' ),
            'create_link' => __( 'Create Protected Mail Link &gt;&gt;', 'email-encoder-bundle' ),
            'output' => __( 'Protected Mail Link (code):', 'email-encoder-bundle' ),
            'powered_by' => $powered_by,
        );

        $form = '<div class="eeb-form" id="' . esc_attr( $form_id ) . '">'
            . '<form>'
            . '<fieldset>'
            . '<div class="input">'
            . '<table>'
            . '<tbody>'
            . '<tr>'
            . '<th><label for="' . esc_attr( $ids['email'] ) . '">' . esc_html( $labels['email'] ) . '</label></th>'
            . '<td><input type="text" class="regular-text eeb-email" id="' . esc_attr( $ids['email'] ) . '" name="eeb-email" /></td>'
            . '</tr>'
            . '<tr>'
            . '<th><label for="' . esc_attr( $ids['display'] ) . '">' . esc_html( $labels['display'] ) . '</label></th>'
            . '<td><input type="text" class="regular-text eeb-display" id="' . esc_attr( $ids['display'] ) . '" name="eeb-display" /></td>'
            . '</tr>'
            . '<tr>'
            . '<th>' . esc_html( $labels['mailto'] ) . '</th>'
            . '<td><span class="eeb-example"></span></td>'
            . '</tr>'
            . '<tr>'
            . '<th><label for="' . esc_attr( $ids['method'] ) . '">' . esc_html( $labels['method'] ) . '</label></th>'
            . '<td><select class="postform eeb-encode-method" id="' . esc_attr( $ids['method'] ) . '" name="eeb-encode-method">'
            . $method_options
            . '</select>'
            . '<input type="button" class="eeb-ajax-encode" name="eeb-ajax-encode" value="' . esc_attr( $labels['create_link'] ) . '" />'
            . '</td>'
            . '</tr>'
            . '</tbody>'
            . '</table>'
            . '</div>'
            . '<div class="eeb-output">'
            . '<table>'
            . '<tbody>'
            . '<tr>'
            . '<th><label for="' . esc_attr( $ids['output'] ) . '">' . esc_html( $labels['output'] ) . '</label></th>'
            . '<td><textarea class="large-text node eeb-encoded-output" id="' . esc_attr( $ids['output'] ) . '" name="eeb-encoded-output" cols="50" rows="4"></textarea></td>'
            . '</tr>'
            . '</tbody>'
            . '</table>'
            . '</div>'
            . $powered_by
            . '</fieldset>'
            . '</form>'
            . '</div>';

         // apply filters — third arg kept as `true` for back-compat with existing
         // `eeb_form_content` filter callbacks that read it as the powered_by toggle.
        $form = apply_filters('eeb_form_content', $form, $labels, true );

        $this->enqueue_form_script( $form_id );

        return $form;
    }


    /**
     * Lazy-enqueue the encoder form's submit-handler script. Called from
     * get_encoder_form() so the script loads exactly when the form
     * renders — no matter the surface (shortcode in a widget, FSE block,
     * eeb_form() in a theme file, etc.). wp_enqueue_script is idempotent,
     * so the admin-side admin_enqueue_scripts path still works fine.
     *
     * Each call also adds the form's id to window.eebEncoderForms, the list of
     * forms the script sets up.
     *
     * @param string $form_id The id of the form's wrapper element.
     */
    private function enqueue_form_script( string $form_id ): void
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
            'security' => wp_create_nonce( 'eeb_form' ),
        ] );

        // Add the form to the list the script sets up. Anything else the page has named
        // eebEncoderForms (such as an element with that id) is replaced by the list.
        wp_add_inline_script(
            'eeb-js-ajax-ef',
            'window.eebEncoderForms = Array.isArray( window.eebEncoderForms ) ? window.eebEncoderForms : [];'
            . 'window.eebEncoderForms.push( ' . wp_json_encode( $form_id ) . ' );',
            'before'
        );
    }


    /**
     * @param int $post_id
     * @return bool
     */
    public function is_post_excluded( ?int $post_id = null )
    {

        $return = false;
        $skip_posts = (string) $this->getSetting( 'skip_posts', true );
        if ( ! empty( $skip_posts ) ) {

            if ( empty( $post_id ) ) {
                global $post;
                if ( ! empty( $post ) ) {
                    $post_id = $post->ID;
                }
            } else {
                $post_id = intval( $post_id );
            }

            $exclude_pages = explode( ',', $skip_posts );

            $exclude_pages_validated = [];

            foreach ( $exclude_pages as $spost_id ) {
                $spost_id = trim( $spost_id );
                if ( is_numeric( $spost_id ) ) {
                    $exclude_pages_validated[] = intval( $spost_id );
                }
            }

            if ( in_array( $post_id, $exclude_pages_validated ) ) {
                $return = true;
            }

        }

        return (bool) apply_filters( 'eeb/validate/is_post_excluded', $return, $post_id, $skip_posts );
    }

    /**
     * Filter if to exclude specific URL parameters from filtering
     *
     * @since 2.2.0
     * @param array< string > $parameters
     * @return boolean
     */
    public function is_query_parameter_excluded( $parameters = null )
    {

        if ( $parameters === null ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only compares the query parameter names with the exclusion list; nothing is saved.
            $parameters = $_GET;
        }

        $return = false;
        $skip_query_parameters = (string) $this->getSetting( 'skip_query_parameters', true );
        if ( ! empty( $skip_query_parameters ) && ! empty( $parameters ) ) {

            $excluded_parameters = explode( ',', $skip_query_parameters );

            // if ( is_array( $excluded_parameters ) ) {

            foreach ( $excluded_parameters as $param ) {
                $param = trim($param);

                if ( isset( $parameters[ $param ] ) ) {
                    $return = true;
                    break;
                }
            }

            // }

        }

        return (bool) apply_filters( 'eeb/validate/is_query_parameter_excluded', $return, $parameters );
    }
}
