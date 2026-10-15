<?php
if ( ! defined( 'ABSPATH' ) ) exit;

function simproba_maybe_show_review_notice() {
    if ( ! current_user_can( 'manage_woocommerce' ) ) return;
    $screen = get_current_screen();
    if ( ! $screen || strpos( $screen->id, 'role_pricing' ) === false ) return;

    $user_id   = get_current_user_id();
    $dismissed = get_user_meta( $user_id, 'simproba_notice_dismissed', true );
    if ( $dismissed ) return;

    $installed = get_option( 'simproba_installed_date' );
    if ( ! $installed ) {
        update_option( 'simproba_installed_date', time() );
        return;
    }
    if ( ( time() - (int) $installed ) / DAY_IN_SECONDS < 30 ) return;
    ?>
    <div id="simproba-notice">
        <span class="simproba-notice-star dashicons dashicons-star-filled"></span>
        <span>
            <?php esc_html_e( "You've been using Simple Role Based Pricing for over 30 days — enjoying it?", 'simple-role-based-pricing' ); ?>
            <a href="https://wordpress.org/support/plugin/simple-role-based-pricing/reviews/#new-post" target="_blank" rel="noopener">
                <?php esc_html_e( 'Leave a review', 'simple-role-based-pricing' ); ?>
            </a>
        </span>
        <button class="simproba-notice-dismiss" id="simproba-dismiss-btn" aria-label="<?php esc_attr_e( 'Dismiss', 'simple-role-based-pricing' ); ?>">&#x2715;</button>
    </div>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        var btn = document.getElementById('simproba-dismiss-btn');
        if (!btn) return;
        btn.addEventListener('click', function() {
            document.getElementById('simproba-notice').style.display = 'none';
            var xhr = new XMLHttpRequest();
            xhr.open('POST', ajaxurl);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            xhr.send('action=simproba_dismiss_notice&nonce=<?php echo esc_js( wp_create_nonce( 'simproba_dismiss_notice' ) ); ?>');
        });
    });
    </script>
    <?php
}
add_action( 'woocommerce_settings_role_pricing', 'simproba_maybe_show_review_notice' );

function simproba_handle_dismiss_notice() {
    check_ajax_referer( 'simproba_dismiss_notice', 'nonce' );
    if ( ! current_user_can( 'manage_woocommerce' ) ) {
        wp_die();
    }
    update_user_meta( get_current_user_id(), 'simproba_notice_dismissed', true );
    wp_die();
}
add_action( 'wp_ajax_simproba_dismiss_notice', 'simproba_handle_dismiss_notice' );
