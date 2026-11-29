<?php
/**
 * Plugin Name:       WP Auto Internal Links
 * Plugin URI:        https://github.com/Azanumer/wp-auto-internal-links
 * Description:       Automatically links keywords in your post content to your own pages — one keyword => one URL, with per-post and per-keyword caps, never inside existing links or headings. Great for internal-linking SEO with zero manual work.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Azanumer
 * Author URI:        https://github.com/Azanumer
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wp-auto-internal-links
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'WAIL_VERSION', '1.0.0' );
define( 'WAIL_OPTION', 'wail_settings' );

/**
 * Default settings.
 *
 * @return array
 */
function wail_default_settings() {
    return array(
        'rules'             => '',
        'max_links_per_post'    => 3,
        'max_links_per_keyword' => 1,
        'case_sensitive'        => 0,
        'skip_headings'         => 1,
        'open_in_new_tab'       => 0,
    );
}

/**
 * Get the merged settings array.
 *
 * @return array
 */
function wail_get_settings() {
    $saved = get_option( WAIL_OPTION, array() );
    if ( ! is_array( $saved ) ) {
        $saved = array();
    }
    return wp_parse_args( $saved, wail_default_settings() );
}

/**
 * Parse the rules textarea into keyword => URL pairs.
 *
 * One rule per line: keyword | https://example.com/page/
 * Lines starting with # are comments. Duplicate keywords: first wins.
 *
 * @param string $raw Raw textarea content.
 * @return array
 */
function wail_parse_rules( $raw ) {
    $rules = array();
    $lines = preg_split( '/\r\n|\r|\n/', (string) $raw );
    foreach ( $lines as $line ) {
        $line = trim( $line );
        if ( '' === $line || '#' === substr( $line, 0, 1 ) ) {
            continue;
        }
        $parts = explode( '|', $line, 2 );
        if ( count( $parts ) < 2 ) {
            continue;
        }
        $keyword = trim( $parts[0] );
        $url     = trim( $parts[1] );
        if ( '' === $keyword || '' === $url ) {
            continue;
        }
        // Only same-site URLs — this plugin is for internal linking.
        $home_host = wp_parse_url( home_url(), PHP_URL_HOST );
        $url_host  = wp_parse_url( $url, PHP_URL_HOST );
        if ( null !== $url_host && $url_host !== $home_host ) {
            continue;
        }
        if ( ! isset( $rules[ $keyword ] ) ) {
            $rules[ $keyword ] = esc_url_raw( $url );
        }
    }
    return $rules;
}

/**
 * Auto-link keywords inside post content.
 *
 * Walks the HTML tag-by-tag so replacements only ever happen in plain text:
 * never inside an existing <a>, never inside a heading (when enabled), and
 * never inside <script>/<style>/<pre>/<code>.
 *
 * @param string $content Post content.
 * @return string
 */
function wail_auto_link_content( $content ) {
    if ( ! is_singular() || '' === trim( $content ) ) {
        return $content;
    }

    $settings = wail_get_settings();
    $rules    = wail_parse_rules( $settings['rules'] );

    /**
     * Filter the keyword => URL rules before linking.
     *
     * @param array $rules Keyword => URL pairs.
     */
    $rules = apply_filters( 'wail_rules', $rules );
    if ( empty( $rules ) ) {
        return $content;
    }

    $max_total   = max( 0, (int) $settings['max_links_per_post'] );
    $max_keyword = max( 1, (int) $settings['max_links_per_keyword'] );
    if ( 0 === $max_total ) {
        return $content;
    }

    // Longest keyword first, so "wordpress hosting" wins over "wordpress".
    $keywords = array_keys( $rules );
    usort( $keywords, function ( $a, $b ) {
        return mb_strlen( $b ) - mb_strlen( $a );
    } );

    $flags   = $settings['case_sensitive'] ? '' : 'i';
    // Unicode word boundaries around each keyword, so "host" never links inside "hosting".
    $pattern = '/(?<![\p{L}\p{N}_])(' . implode( '|', array_map( function ( $keyword ) {
        return preg_quote( $keyword, '/' );
    }, $keywords ) ) . ')(?![\p{L}\p{N}_])/u' . $flags;

    $linked_total   = 0;
    $linked_keyword = array();
    $skip_headings  = ! empty( $settings['skip_headings'] );
    $new_tab        = ! empty( $settings['open_in_new_tab'] );

    // Split into tags and text, keeping the delimiters.
    $parts = preg_split( '/(<[^>]+>)/', $content, -1, PREG_SPLIT_DELIM_CAPTURE );
    if ( false === $parts ) {
        return $content;
    }

    $in_link   = false;
    $in_skip   = false; // <script>, <style>, <pre>, <code>
    $in_head   = false; // <h1>–<h6>
    $skip_tags = array( 'script', 'style', 'pre', 'code' );

    foreach ( $parts as &$part ) {
        if ( '' === $part ) {
            continue;
        }

        // Tag chunk: update state, never link inside it.
        if ( '<' === substr( $part, 0, 1 ) ) {
            if ( preg_match( '/^<\s*\/\s*([a-z0-9]+)/i', $part, $m ) ) {
                $tag = strtolower( $m[1] );
                if ( 'a' === $tag ) {
                    $in_link = false;
                } elseif ( in_array( $tag, $skip_tags, true ) ) {
                    $in_skip = false;
                } elseif ( preg_match( '/^h[1-6]$/', $tag ) ) {
                    $in_head = false;
                }
            } elseif ( preg_match( '/^<\s*([a-z0-9]+)/i', $part, $m ) ) {
                $tag = strtolower( $m[1] );
                if ( 'a' === $tag ) {
                    $in_link = true;
                } elseif ( in_array( $tag, $skip_tags, true ) ) {
                    $in_skip = true;
                } elseif ( preg_match( '/^h[1-6]$/', $tag ) ) {
                    $in_head = true;
                }
            }
            continue;
        }

        // Text chunk: skip it when we are inside a link, code, or (optionally) a heading.
        if ( $in_link || $in_skip || ( $skip_headings && $in_head ) ) {
            continue;
        }
        if ( $linked_total >= $max_total ) {
            break;
        }

        $part = preg_replace_callback(
            $pattern,
            function ( $matches ) use ( $rules, $keywords, &$linked_total, &$linked_keyword, $max_total, $max_keyword, $new_tab, $settings ) {
                if ( $linked_total >= $max_total ) {
                    return $matches[0];
                }

                // Find which keyword matched (case-insensitive match against the keyword list).
                $matched = null;
                foreach ( $keywords as $keyword ) {
                    if ( $settings['case_sensitive'] ) {
                        if ( $matches[0] === $keyword ) {
                            $matched = $keyword;
                            break;
                        }
                    } elseif ( 0 === strcasecmp( $matches[0], $keyword ) ) {
                        $matched = $keyword;
                        break;
                    }
                }
                if ( null === $matched ) {
                    return $matches[0];
                }

                $count = isset( $linked_keyword[ $matched ] ) ? $linked_keyword[ $matched ] : 0;
                if ( $count >= $max_keyword ) {
                    return $matches[0];
                }

                $linked_keyword[ $matched ] = $count + 1;
                $linked_total++;

                $target = $new_tab ? ' target="_blank" rel="noopener"' : '';
                return '<a href="' . esc_url( $rules[ $matched ] ) . '"' . $target . '>' . esc_html( $matches[0] ) . '</a>';
            },
            $part
        );
    }
    unset( $part );

    return implode( '', $parts );
}
add_filter( 'the_content', 'wail_auto_link_content', 12 );

/**
 * Sanitise settings on save.
 *
 * @param array $input Raw submitted values.
 * @return array
 */
function wail_sanitize_settings( $input ) {
    $output = wail_default_settings();

    if ( isset( $input['rules'] ) ) {
        $output['rules'] = sanitize_textarea_field( wp_unslash( $input['rules'] ) );
    }
    if ( isset( $input['max_links_per_post'] ) ) {
        $output['max_links_per_post'] = max( 0, min( 50, (int) $input['max_links_per_post'] ) );
    }
    if ( isset( $input['max_links_per_keyword'] ) ) {
        $output['max_links_per_keyword'] = max( 1, min( 10, (int) $input['max_links_per_keyword'] ) );
    }
    $output['case_sensitive']  = ! empty( $input['case_sensitive'] ) ? 1 : 0;
    $output['skip_headings']   = ! empty( $input['skip_headings'] ) ? 1 : 0;
    $output['open_in_new_tab'] = ! empty( $input['open_in_new_tab'] ) ? 1 : 0;

    return $output;
}

/**
 * Register the settings page.
 */
function wail_register_settings() {
    register_setting( 'wail_settings_group', WAIL_OPTION, array(
        'sanitize_callback' => 'wail_sanitize_settings',
        'default'           => wail_default_settings(),
    ) );

    add_settings_section(
        'wail_main',
        __( 'Internal linking rules', 'wp-auto-internal-links' ),
        '__return_false',
        'wail-settings'
    );

    add_settings_field( 'wail_rules', __( 'Keyword rules', 'wp-auto-internal-links' ), 'wail_field_rules', 'wail-settings', 'wail_main' );
    add_settings_field( 'wail_max_links_per_post', __( 'Max links per post', 'wp-auto-internal-links' ), 'wail_field_number', 'wail-settings', 'wail_main', array( 'key' => 'max_links_per_post', 'min' => 0, 'max' => 50 ) );
    add_settings_field( 'wail_max_links_per_keyword', __( 'Max links per keyword', 'wp-auto-internal-links' ), 'wail_field_number', 'wail-settings', 'wail_main', array( 'key' => 'max_links_per_keyword', 'min' => 1, 'max' => 10 ) );
    add_settings_field( 'wail_case_sensitive', __( 'Case sensitive', 'wp-auto-internal-links' ), 'wail_field_checkbox', 'wail-settings', 'wail_main', array( 'key' => 'case_sensitive', 'label' => __( 'Only link keywords with exactly this capitalisation.', 'wp-auto-internal-links' ) ) );
    add_settings_field( 'wail_skip_headings', __( 'Skip headings', 'wp-auto-internal-links' ), 'wail_field_checkbox', 'wail-settings', 'wail_main', array( 'key' => 'skip_headings', 'label' => __( 'Never link inside H1–H6 headings.', 'wp-auto-internal-links' ) ) );
    add_settings_field( 'wail_open_in_new_tab', __( 'Open in new tab', 'wp-auto-internal-links' ), 'wail_field_checkbox', 'wail-settings', 'wail_main', array( 'key' => 'open_in_new_tab', 'label' => __( 'Add target="_blank" to auto-inserted links.', 'wp-auto-internal-links' ) ) );
}
add_action( 'admin_init', 'wail_register_settings' );

/**
 * Add the settings page under Settings.
 */
function wail_add_settings_page() {
    add_options_page(
        __( 'Auto Internal Links', 'wp-auto-internal-links' ),
        __( 'Auto Internal Links', 'wp-auto-internal-links' ),
        'manage_options',
        'wail-settings',
        'wail_render_settings_page'
    );
}
add_action( 'admin_menu', 'wail_add_settings_page' );

/**
 * Render the settings page.
 */
function wail_render_settings_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'wp-auto-internal-links' ) );
    }
    $settings = wail_get_settings();
    $count    = count( wail_parse_rules( $settings['rules'] ) );
    ?>
    <div class="wrap">
        <h1><?php esc_html_e( 'Auto Internal Links', 'wp-auto-internal-links' ); ?></h1>
        <p><?php esc_html_e( 'Every time a post is viewed, its content is scanned for your keywords and the first occurrence of each is linked to the page you chose. Nothing is stored in the post itself — change a rule and every post updates instantly.', 'wp-auto-internal-links' ); ?></p>
        <form method="post" action="options.php">
            <?php
            settings_fields( 'wail_settings_group' );
            do_settings_sections( 'wail-settings' );
            submit_button();
            ?>
        </form>
        <p><?php printf( esc_html__( '%d valid rule(s) currently active.', 'wp-auto-internal-links' ), (int) $count ); ?></p>
    </div>
    <?php
}

/**
 * Rules textarea field.
 */
function wail_field_rules() {
    $settings = wail_get_settings();
    ?>
    <textarea name="<?php echo esc_attr( WAIL_OPTION ); ?>[rules]" rows="10" cols="80" class="large-text code"><?php echo esc_textarea( $settings['rules'] ); ?></textarea>
    <p class="description">
        <?php esc_html_e( 'One rule per line: keyword | URL. Lines starting with # are comments. Only same-site URLs are accepted — external URLs are skipped.', 'wp-auto-internal-links' ); ?><br />
        <code>wordpress hosting | /hosting/</code><br />
        <code>speed optimization | https://example.com/speed/</code>
    </p>
    <?php
}

/**
 * Number field.
 *
 * @param array $args Field args (key, min, max).
 */
function wail_field_number( $args ) {
    $settings = wail_get_settings();
    $key      = $args['key'];
    ?>
    <input type="number" name="<?php echo esc_attr( WAIL_OPTION ); ?>[<?php echo esc_attr( $key ); ?>]" value="<?php echo (int) $settings[ $key ]; ?>" min="<?php echo (int) $args['min']; ?>" max="<?php echo (int) $args['max']; ?>" class="small-text" />
    <?php
}

/**
 * Generic checkbox field.
 *
 * @param array $args Field args (key, label).
 */
function wail_field_checkbox( $args ) {
    $settings = wail_get_settings();
    $key      = $args['key'];
    ?>
    <label>
        <input type="checkbox" name="<?php echo esc_attr( WAIL_OPTION ); ?>[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( ! empty( $settings[ $key ] ) ); ?> />
        <?php echo esc_html( $args['label'] ); ?>
    </label>
    <?php
}
