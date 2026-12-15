<?php

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'rutamatriz_code' );
delete_option( 'rutamatriz_connection' );
wp_clear_scheduled_hook( 'rutamatriz_daily_sync' );
