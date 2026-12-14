/* Email Encoder: the encoder form of [eeb_form], eeb_form() and the Tools tab */
/*global jQuery, eeb_ef, window, document*/
jQuery( function ( $ ) {

    'use strict';

    // Only the forms the plugin rendered on this page are set up. Each one gets
    // a new random id, which EncoderForm::enqueue_form_script() adds to this
    // list. Post content can copy the form's classes or ids, but not these ids,
    // so markup outside the forms is never read or written here.
    var formIds = Array.isArray( window.eebEncoderForms ) ? window.eebEncoderForms : [];
    var setUp = {};

    // The preview links only an address that looks like one, so its href is
    // always a plain mailto: link.
    var isEmail = function ( value ) {
        return /^[^\s@<>"'\\]+@[^\s@<>"'\\.]+(\.[^\s@<>"'\\.]+)+$/.test( value );
    };

    var setUpForm = function ( root ) {
        var $wrap = $( root );
        var $email = $wrap.find( '.eeb-email' );
        var $display = $wrap.find( '.eeb-display' );
        var $method = $wrap.find( '.eeb-encode-method' );
        var $output = $wrap.find( '.eeb-output' );
        var $code = $wrap.find( '.eeb-encoded-output' );
        var example = $wrap.find( '.eeb-example' ).get( 0 );
        var prevEmail;

        // get encoded email ( ajax call )
        var getEncoded = function () {
            var email = $email.val();

            // stop when email field is empty
            if ( ! email ) {
                return;
            }

            // empty the output field
            $code.val( '' );

            // get the encoded email link: code to copy, kept as text
            $.post( eeb_ef.ajaxurl, {
                action: 'eeb_get_email_form_output',
                eebsec: eeb_ef.security,
                eebEmail: email,
                eebDisplay: $display.val() || email,
                eebMethod: $method.val()
            }, function ( response ) {
                $code.val( response );
                $output.fadeIn();
            }, 'text' );
        };

        // show an example of how the link will appear on the page. It is built
        // from DOM nodes: the display text is set as text, never read as HTML.
        var showExample = function () {
            var email = String( $email.val() || '' ).trim();
            var display = String( $display.val() || '' );
            var link;

            if ( ! example ) {
                return;
            }

            example.textContent = '';

            if ( display.length > 0 ) {
                link = document.createElement( 'a' );

                if ( isEmail( email ) ) {
                    link.setAttribute( 'href', 'mailto:' + email );
                }

                link.textContent = display;
                example.appendChild( link );
                $( example ).closest( 'tr' ).fadeIn();
            } else {
                $( example ).closest( 'tr' ).fadeOut();
            }

            // clear code field
            $output.fadeOut();
            $code.val( '' );
        };

        // hide output
        $output.hide();

        // auto-set display field
        $email.on( 'input', function () {
            var email = $email.val();
            var display = $display.val();

            if ( ! display || display === prevEmail ) {
                $display.val( email );
            }

            prevEmail = email;
        } );

        // update the example while typing, and now for values the browser
        // kept (for example after going back to the page)
        $email.add( $display ).on( 'input', showExample );
        showExample();

        $method.on( 'change keyup', getEncoded );

        $wrap.find( '.eeb-ajax-encode' ).on( 'click', getEncoded );
    };

    $.each( formIds, function ( i, id ) {
        var root = typeof id === 'string' ? document.getElementById( id ) : null;

        if ( root && ! setUp[ id ] ) {
            setUp[ id ] = true;
            setUpForm( root );
        }
    } );

} );
