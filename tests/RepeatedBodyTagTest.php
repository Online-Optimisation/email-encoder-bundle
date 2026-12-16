<?php

declare( strict_types=1 );

use PHPUnit\Framework\TestCase;

/**
 * Regression test for the "page cut off with Full protection" bug (reported on
 * the WordPress.org forum).
 *
 * filter_page splits the page into the head, the <body> tag and the body with
 * `preg_split( '/(<body(([^>]*)>))/is', ... )` and rebuilds it from pieces
 * [0], [1] and [4]. Without a limit the split also cut at every later "<body",
 * such as a string inside an inline script, so everything from the second
 * "<body" to </html> (the rest of the content, the footer, the footer scripts
 * and the closing tags) was dropped from the page.
 *
 * The fix: split only at the first <body> tag. These tests feed a page with a
 * second "<body" and assert the whole page comes back, with its emails still
 * protected.
 */
final class RepeatedBodyTagTest extends TestCase
{
    private const HEAD = "<!DOCTYPE html>\n<html lang=\"en\">\n<head>\n<title>Body twice</title>\n</head>\n";

    private function filters()
    {
        return EEB()->validate->filters;
    }

    /**
     * A full page whose body holds an inline script with a "<body>" string,
     * followed by more content, a footer and a footer script.
     */
    private function page_with_second_body(): string
    {
        return self::HEAD
             . "<body class=\"page\">\n"
             . "<script>var test = '<body>';</script>\n"
             . "<p id=\"after-second-body\">Contact: after-second@example.com</p>\n"
             . "<footer>FOOTER-MARKER</footer>\n"
             . "<script>/* footer script */</script>\n"
             . "</body>\n"
             . "</html>";
    }

    public function test_page_is_not_cut_off_at_a_second_body_tag(): void
    {
        $result = $this->filters()->filter_page( $this->page_with_second_body(), 'with_javascript' );

        $this->assertStringEndsWith(
            "<footer>FOOTER-MARKER</footer>\n<script>/* footer script */</script>\n</body>\n</html>",
            $result
        );
        $this->assertStringStartsWith(
            self::HEAD . "<body class=\"page\">\n<script>var test = '<body>';</script>\n",
            $result
        );
        $this->assertSame( 1, substr_count( $result, '</body>' ) );
    }

    public function test_email_after_a_second_body_tag_is_still_protected(): void
    {
        $result = $this->filters()->filter_page( $this->page_with_second_body(), 'with_javascript' );

        $this->assertStringContainsString( '<p id="after-second-body">Contact: ', $result );
        $this->assertStringNotContainsString( 'after-second@example.com', $result );
        $this->assertMatchesRegularExpression( '#<p id="after-second-body">Contact: (?!</p>).+?</p>#s', $result );
    }

    public function test_body_string_in_a_head_script_does_not_drop_the_body(): void
    {
        $html = "<!DOCTYPE html>\n<html lang=\"en\">\n<head>\n"
              . "<script>var tpl = '<body>';</script>\n"
              . "</head>\n"
              . "<body class=\"page\">\n"
              . "<p id=\"after-head-script\">Contact: head-script@example.com</p>\n"
              . "<footer>FOOTER-MARKER</footer>\n"
              . "</body>\n"
              . "</html>";

        $result = $this->filters()->filter_page( $html, 'with_javascript' );

        $this->assertStringEndsWith( "<footer>FOOTER-MARKER</footer>\n</body>\n</html>", $result );
        $this->assertStringContainsString( "<script>var tpl = '<body>';</script>", $result );
        $this->assertStringContainsString( '<body class="page">', $result );
        $this->assertStringContainsString( '<p id="after-head-script">Contact: ', $result );
        $this->assertStringNotContainsString( 'head-script@example.com', $result );
    }

    public function test_normal_page_without_emails_is_returned_unchanged(): void
    {
        // Guardrail: a page with a single <body> tag (here spread over two lines)
        // and nothing to protect comes back exactly as it went in.
        $html = "<!DOCTYPE html>\n<html lang=\"en\">\n<head>\n<title>Normal</title>\n</head>\n"
              . "<body class=\"home\"\n  data-page=\"1\">\n"
              . "<p>No address here.</p>\n"
              . "</body>\n"
              . "</html>";

        $result = $this->filters()->filter_page( $html, 'with_javascript' );

        $this->assertSame( $html, $result );
    }

    public function test_normal_page_keeps_head_and_body_tag_and_protects_email(): void
    {
        // Guardrail: the split stays case-insensitive and a normal page keeps its
        // head, its <body> tag and its end, with the email protected.
        $head = "<!DOCTYPE html>\n<html lang=\"en\">\n<head>\n<title>Normal</title>\n</head>\n";
        $html = $head
              . "<BODY class=\"home\">\n"
              . "<p id=\"contact\">Contact: normal@example.com</p>\n"
              . "<footer>FOOTER-MARKER</footer>\n"
              . "</BODY>\n"
              . "</html>";

        $result = $this->filters()->filter_page( $html, 'with_javascript' );

        $this->assertStringStartsWith( $head . "<BODY class=\"home\">\n", $result );
        $this->assertStringEndsWith( "<footer>FOOTER-MARKER</footer>\n</BODY>\n</html>", $result );
        $this->assertStringContainsString( '<p id="contact">Contact: ', $result );
        $this->assertStringNotContainsString( 'normal@example.com', $result );
    }
}
