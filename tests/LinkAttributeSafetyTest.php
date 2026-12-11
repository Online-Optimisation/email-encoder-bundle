<?php

declare( strict_types=1 );

use PHPUnit\Framework\TestCase;
use OnlineOptimisation\EmailEncoderBundle\Validate\Encoding;

/**
 * Protected links rebuilt from page HTML must keep exactly the attributes the page had.
 *
 * CVE-2026-131691 (Wordfence, 2026-12): with "Automatic (no JavaScript)" protection, a
 * comment link <a href="mailto:x\x22 onclick=...">: shortcode_parse_atts() turned \x22
 * into a quote and antispambot() re-emitted it raw, so the onclick broke out of the href.
 * Fixed in 2.5.6 with CVE-2026-111803 (the tel: variant); these tests run the whole
 * filter, as the page does, rather than the encoder alone.
 */
final class LinkAttributeSafetyTest extends TestCase
{
    private const OPTIONS = 'WP_Email_Encoder_Bundle_options';

    /** @var array<string, mixed> */
    private array $saved_options = [];

    protected function setUp(): void
    {
        $this->saved_options = (array) get_option( self::OPTIONS, [] );

        // Image mode needs GD and a signed URL; the text methods are what is under test.
        $this->setOptions( [ 'convert_plain_to_image' => 0 ] );
    }

    protected function tearDown(): void
    {
        update_option( self::OPTIONS, $this->saved_options );
        EEB()->settings->reload_settings();
    }

    /**
     * @param array<string, mixed> $values
     */
    private function setOptions( array $values ): void
    {
        update_option( self::OPTIONS, array_merge( (array) get_option( self::OPTIONS, [] ), $values ) );
        EEB()->settings->reload_settings();
    }

    // =========================================================
    // CVE-2026-131691 — mailto href in a comment, no-JavaScript method
    // =========================================================

    /**
     * Comment HTML as KSES stores it. 50 copies: antispambot() left the quote raw half
     * the time, so 2.5.5 produced a live onclick on nearly every run.
     *
     * @dataProvider provide_comment_link_payloads
     */
    public function test_comment_mailto_link_cannot_add_attributes( string $link ): void
    {
        $content = '<p>' . str_repeat( $link, 50 ) . '</p>';

        $filtered = EEB()->validate->filters->filter_content( $content, 'without_javascript' );

        $this->assertAnchorsOnlyHave( $filtered, [ 'href', 'class', 'data-wpel-link', 'rel', 'title' ] );
    }

    /**
     * @return array<string, array{string}>
     */
    public function provide_comment_link_payloads(): array
    {
        return [
            'C-style escape \x22'  => [ '<a href="mailto:a@b.co\x22 onclick=alert(1)//" rel="nofollow ugc">x</a>' ],
            'C-style escape \042'  => [ '<a href="mailto:a@b.co\042 onclick=alert(1)//" rel="nofollow ugc">x</a>' ],
            'entity-encoded quote' => [ '<a href="mailto:a@b.co&quot; onclick=alert(1)//" rel="nofollow ugc">x</a>' ],
            'quote in single-quoted value' => [ '<a href=\'mailto:a@b.co" onclick="alert(1)//\' rel="nofollow ugc">x</a>' ],
            'escape in the title'  => [ '<a href="mailto:a@b.co" title="t\x22 onclick=alert(1)//">x</a>' ],
            'email as the display' => [ '<a href="mailto:a@b.co\x22 onclick=alert(1)//">a@b.co</a>' ],
        ];
    }

    /** The same comment link with JavaScript protection (the default method). */
    public function test_comment_mailto_link_cannot_add_attributes_with_javascript(): void
    {
        $content = '<p>' . str_repeat( '<a href="mailto:a@b.co\x22 onclick=alert(1)//">x</a>', 50 ) . '</p>';

        $filtered = EEB()->validate->filters->filter_content( $content, 'with_javascript' );

        $this->assertAnchorsOnlyHave( $filtered, [ 'href', 'class', 'data-wpel-link', 'data-enc-email', 'title' ] );
    }

    /** CVE-2026-111803, the tel: variant, through the filter too. */
    public function test_comment_tel_link_cannot_add_attributes(): void
    {
        $this->setOptions( [ 'custom_href_attr' => 'tel' ] );

        $content = '<p>' . str_repeat( '<a href="tel:1\x22 onclick=alert(1)//" rel="nofollow ugc">t</a>', 50 ) . '</p>';

        foreach ( [ 'without_javascript', 'with_javascript' ] as $method ) {
            $filtered = EEB()->validate->filters->filter_content( $content, $method );

            $this->assertAnchorsOnlyHave( $filtered, [ 'href', 'class', 'data-wpel-link', 'rel' ] );
        }
    }

    // =========================================================
    // "@" attribute expansion
    // =========================================================

    /**
     * A title that starts with "@" is text. It was split into a new "@click" attribute,
     * which Alpine.js or Vue run as an event handler.
     */
    public function test_title_starting_with_at_stays_a_title(): void
    {
        $attrs = EEB()->helpers->parse_html_attributes( 'href="mailto:a@b.co" title="@click=alert(1)"' );

        $this->assertSame( [ 'href' => 'mailto:a@b.co', 'title' => '@click=alert(1)' ], $attrs );

        $link = '<a href="mailto:a@b.co" title="@click=alert(document.domain)">x</a>';

        foreach ( [ 'without_javascript', 'with_javascript' ] as $method ) {
            $filtered = EEB()->validate->filters->filter_content( $link, $method );

            $this->assertStringNotContainsString( ' @click', $filtered, $method . ': the title became an attribute' );
        }
    }

    public function test_title_with_a_handle_is_kept(): void
    {
        $attrs = EEB()->helpers->parse_html_attributes( 'href="mailto:a@b.co" title="@oojosh on WordPress.org"' );

        $this->assertSame( '@oojosh on WordPress.org', $attrs['title'] );
    }

    /** Alpine attributes written on the link itself are still rebuilt (since 2.1.4). */
    public function test_alpine_attribute_on_the_link_is_kept(): void
    {
        $attrs = EEB()->helpers->parse_html_attributes( 'href="mailto:a@b.co" @click="open()" class="c"' );

        $this->assertSame( [ 'href' => 'mailto:a@b.co', '@click' => 'open()', 'class' => 'c' ], $attrs );
    }

    /** shortcode_parse_atts() returns a string when it finds nothing: no fatal error. */
    public function test_attributes_that_cannot_be_parsed_give_an_empty_array(): void
    {
        $this->assertSame( [], EEB()->helpers->parse_html_attributes( '' ) );
    }

    // =========================================================
    // Non-ASCII href (regression in 2.5.6)
    // =========================================================

    /**
     * antispambot() works byte by byte; with esc_attr() on top, a multibyte character
     * split into an entity and a raw byte made the whole href empty (about 3 runs in 4
     * for this address).
     */
    public function test_non_ascii_href_survives_without_javascript(): void
    {
        $encoding = new Encoding();
        $href     = 'mailto:info@example.de?subject=Grüße aus Köln';

        for ( $i = 0; $i < 30; $i++ ) {
            $html = $encoding->create_protected_mailto( 'Schreiben Sie uns', [ 'href' => $href ], 'without_javascript' );

            $this->assertSame( $href, $this->firstAnchor( $html )->getAttribute( 'href' ) );
        }
    }

    public function test_non_ascii_custom_href_and_title_survive(): void
    {
        $encoding = new Encoding();
        $attrs    = [
            'href'  => 'tel:+4912345678',
            'title' => 'Rufen Sie uns an (Büro)',
        ];

        for ( $i = 0; $i < 30; $i++ ) {
            $anchor = $this->firstAnchor( $encoding->create_protected_href_att( 'Anrufen', $attrs, 'without_javascript' ) );

            $this->assertSame( $attrs['href'], $anchor->getAttribute( 'href' ) );
            $this->assertSame( $attrs['title'], $anchor->getAttribute( 'title' ) );
        }
    }

    public function test_antispambot_utf8_keeps_ascii_obfuscated(): void
    {
        $out = ( new Encoding() )->antispambot_utf8( 'a@b.co' );

        $this->assertStringContainsString( '&#64;', $out, 'antispambot() always encodes the @' );
        $this->assertSame( 'a@b.co', html_entity_decode( $out, ENT_QUOTES, 'UTF-8' ) );
    }

    // =========================================================
    // Custom href schemes
    // =========================================================

    /** A "/" in the setting ended the regex early: the warning wiped the page content. */
    public function test_custom_href_setting_is_quoted_in_the_regex(): void
    {
        $this->setOptions( [ 'custom_href_attr' => 'tel, web+x/y,' ] );

        $filtered = EEB()->validate->filters->filter_custom_links( '<p><a href="tel:123">Call</a></p>', 'without_javascript' );

        $this->assertStringContainsString( '<p>', $filtered );
        $this->assertStringContainsString( 'eeb-sd', $filtered, 'The tel: link is still protected' );
    }

    // =========================================================
    // Helpers
    // =========================================================

    /**
     * @param string[] $allowed
     */
    private function assertAnchorsOnlyHave( string $html, array $allowed ): void
    {
        $dom = $this->dom( $html );

        $anchors = $dom->getElementsByTagName( 'a' );
        $this->assertGreaterThan( 0, $anchors->length, 'No anchor in output' );

        foreach ( $anchors as $anchor ) {
            foreach ( $anchor->attributes as $attr ) {
                $this->assertContains(
                    strtolower( $attr->name ),
                    $allowed,
                    'Unexpected attribute "' . $attr->name . '" on anchor: attribute breakout'
                );
            }
        }
    }

    private function firstAnchor( string $html ): \DOMElement
    {
        $anchor = $this->dom( $html )->getElementsByTagName( 'a' )->item( 0 );
        $this->assertInstanceOf( \DOMElement::class, $anchor, 'No anchor in output' );

        return $anchor;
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
