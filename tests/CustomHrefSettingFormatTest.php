<?php

declare( strict_types=1 );

use PHPUnit\Framework\TestCase;

/**
 * "Protect custom href attributes" (custom_href_attr) must accept a scheme written the way
 * the field's own label writes it.
 *
 * The setting was split on commas only, and each entry was matched as NAME followed by a
 * colon. "tel:", the form the label shows ("such as tel:, ftp:, file:"), looked for
 * "tel::" and left every tel link on the page readable; "tel://", "sms tel" and "sms;tel"
 * matched nothing either.
 */
final class CustomHrefSettingFormatTest extends TestCase
{
    private const OPTIONS = 'WP_Email_Encoder_Bundle_options';

    private const HREF = 'tel:+15555550123';

    private const DISPLAY = '555-0123';

    private const LINK = '<a href="tel:+15555550123">555-0123</a>';

    private const PAGE = '<footer><p>' . self::LINK . '</p></footer>';

    /** Added by create_protected_href_att() only; the page markup never has it. */
    private const MARKER = 'data-wpel-link="ignore"';

    private const MAILTO_HREF = 'mailto:info@example.com';

    private const MAILTO_PAGE = '<p><a href="mailto:info@example.com">Email us</a></p>';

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

    private function filter( string $setting, string $method, string $html ): string
    {
        $this->setOptions( [ 'custom_href_attr' => $setting ] );

        return EEB()->validate->filters->filter_content( $html, $method );
    }

    /**
     * @dataProvider provide_loose_settings
     */
    public function test_scheme_written_with_colon_or_other_separators_is_protected( string $setting, string $method ): void
    {
        $this->assertProtectedOnce( $this->filter( $setting, $method, self::PAGE ), $setting );
    }

    /**
     * @return array<string, array{string, string}>
     */
    public function provide_loose_settings(): array
    {
        return $this->withMethods( [ 'tel:', 'tel://', ' TEL: ', 'sms, tel:', 'sms tel', 'sms;tel' ] );
    }

    /**
     * @dataProvider provide_plain_settings
     */
    public function test_plain_scheme_names_still_work( string $setting, string $method ): void
    {
        $this->assertProtectedOnce( $this->filter( $setting, $method, self::PAGE ), $setting );
    }

    /**
     * @return array<string, array{string, string}>
     */
    public function provide_plain_settings(): array
    {
        return $this->withMethods( [ 'tel', 'Tel', 'tel, sms', 'web+x/y,tel' ] );
    }

    /**
     * @dataProvider provide_unlisted_settings
     */
    public function test_unlisted_scheme_is_left_alone( string $setting, string $method ): void
    {
        $this->assertSame( self::PAGE, $this->filter( $setting, $method, self::PAGE ) );
    }

    /**
     * @return array<string, array{string, string}>
     */
    public function provide_unlisted_settings(): array
    {
        return $this->withMethods( [ 'sms:' ] );
    }

    /**
     * A scheme listed twice must be applied once. A second pass matched the protected link
     * whenever antispambot() left "tel:" raw (1 in 16) and encoded the href a second time,
     * which breaks the link. 200 links make that near certain to show.
     *
     * @dataProvider provide_duplicate_settings
     */
    public function test_scheme_listed_twice_is_protected_once( string $setting, string $method ): void
    {
        $copies = 200;

        $filtered = $this->filter( $setting, $method, str_repeat( self::PAGE, $copies ) );

        $this->assertStringNotContainsString( self::LINK, $filtered, 'A tel link was left unprotected' );
        $this->assertSame( $copies, substr_count( $filtered, self::MARKER ) );

        preg_match_all( '/<a\s[^>]*?\bhref="([^"]*)"/i', $filtered, $matches );
        $this->assertCount( $copies, $matches[1] );

        foreach ( $matches[1] as $href ) {
            $this->assertSame( self::HREF, html_entity_decode( $href, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), 'The href was encoded twice' );
        }
    }

    /**
     * @return array<string, array{string, string}>
     */
    public function provide_duplicate_settings(): array
    {
        return $this->withMethods( [ 'tel, tel:', 'tel, tel' ] );
    }

    /**
     * "mailto" in the field must not start a custom href pass: filter_mailto_links() has
     * already protected those links. Without JavaScript, that pass matched every protected
     * mailto whose "mailto:" antispambot() left raw (about 1 in 128) and encoded its href a
     * second time, which breaks the link. 1000 links make that near certain to show.
     *
     * @dataProvider provide_mailto_settings
     */
    public function test_mailto_in_the_setting_does_not_encode_mailto_links_twice( string $setting ): void
    {
        $copies = 1000;

        $filtered = $this->filter( $setting, 'without_javascript', str_repeat( self::MAILTO_PAGE, $copies ) );

        $this->assertStringNotContainsString( 'href="' . self::MAILTO_HREF . '"', $filtered, 'A mailto link was left unprotected' );
        $this->assertSame( $copies, substr_count( $filtered, self::MARKER ) );

        preg_match_all( '/<a\s[^>]*?\bhref="([^"]*)"/i', $filtered, $matches );
        $this->assertCount( $copies, $matches[1] );

        $broken = [];
        foreach ( $matches[1] as $href ) {
            $decoded = html_entity_decode( $href, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
            if ( $decoded !== self::MAILTO_HREF ) {
                $broken[] = $decoded;
            }
        }

        $this->assertSame(
            [],
            $broken,
            count( $broken ) . ' of ' . $copies . ' mailto hrefs were encoded twice with custom_href_attr "' . $setting . '"'
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public function provide_mailto_settings(): array
    {
        return [
            '"tel, mailto:"' => [ 'tel, mailto:' ],
            '"tel, mailto"'  => [ 'tel, mailto' ],
        ];
    }

    /**
     * @param list<string> $settings
     * @return array<string, array{string, string}>
     */
    private function withMethods( array $settings ): array
    {
        $cases = [];

        foreach ( $settings as $setting ) {
            foreach ( [ 'with_javascript', 'without_javascript' ] as $method ) {
                $cases[ '"' . $setting . '" ' . $method ] = [ $setting, $method ];
            }
        }

        return $cases;
    }

    private function assertProtectedOnce( string $filtered, string $setting ): void
    {
        $this->assertStringNotContainsString(
            self::LINK,
            $filtered,
            'The tel link was output unprotected with custom_href_attr "' . $setting . '"'
        );
        $this->assertSame( 1, substr_count( $filtered, self::MARKER ), 'Expected exactly one protected link' );
        $this->assertStringNotContainsString( self::DISPLAY, $filtered, 'The number must not be readable in the source' );
        $this->assertStringStartsWith( '<footer><p><a ', $filtered );
        $this->assertStringEndsWith( '</a></p></footer>', $filtered );

        $this->assertSame( 1, preg_match( '/<a\s[^>]*?\bhref="([^"]*)"/i', $filtered, $match ) );
        $this->assertSame(
            self::HREF,
            html_entity_decode( $match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
            'The protected href must still be the tel link once decoded'
        );
    }
}
