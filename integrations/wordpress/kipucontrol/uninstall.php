<?php

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'kipucontrol_code' );
delete_option( 'kipucontrol_connection' );
wp_clear_scheduled_hook( 'kipucontrol_daily_sync' );
