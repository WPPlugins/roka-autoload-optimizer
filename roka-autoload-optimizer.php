<?php
/*
Plugin Name: ROKA Autoload Optimizer
Description: Smart optimizer for the autoload status of the WordPress options table
Version: 2.4
Author: ROKA
Author URI: https://rokaweb.ir/
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
*/

if ( ! defined( 'ABSPATH' ) ) exit;

class ROKA_Autoload_Optimizer {
	const REPORT_TRANSIENT = 'roka_autoload_report';
	const REPORT_TTL       = 15 * DAY_IN_SECONDS;
	const DATA_DIR         = 'roka-autoload-optimizer';
	const DB_NAME_OPTION   = 'roka_autoload_optimizer_db_name';
	const DONE_OPTION      = 'roka_autoload_optimizer_done';
	const TARGET_REQUESTS  = 20;

	private $db;
	private static $stopped = false;
	private $current_options = [];
	private $request_id;

	private $core_whitelist = [
		'siteurl',
		'home',
		'blogname',
		'template',
		'stylesheet',
		'active_plugins',
		'cron',
		'wp_user_roles', // replaced in the constructor with the real prefix: {prefix}user_roles
		'WPLANG',
		'can_compress_scripts',
		'auto_core_update_failed',
		'blogdescription',
		'blog_charset',
		'permalink_structure',
		'timezone_string',
		'gmt_offset',
		'date_format',
		'time_format',
		'show_on_front',
		'page_on_front',
		'page_for_posts',
		'posts_per_page'
	];

	private $strings = [
		'sqlite_missing' => [
			'fa' => 'افزونه ROKA Autoload Optimizer: کلاس SQLite3 در سرور شما فعال نیست.',
			'en' => 'ROKA Autoload Optimizer: the SQLite3 class is not enabled on your server.',
		],
		'menu_title' => [
			'fa' => 'بهینه‌ساز Autoload',
			'en' => 'Autoload Optimizer',
		],
		'page_title' => [
			'fa' => 'بهینه‌ساز وضعیت Autoload تنظیمات',
			'en' => 'Options Autoload Optimizer',
		],
		'intro' => [
			'fa' => 'این ابزار مصرف واقعی تنظیمات را در طول ۲۰ درخواست تحلیل کرده و ستون autoload دیتابیس را بهینه می‌کند.',
			'en' => 'This tool analyzes real option usage over 20 requests and optimizes the autoload column of your database.',
		],
		'todo_title' => [
			'fa' => 'چه کاری باید انجام دهید؟',
			'en' => 'What you need to do',
		],
		'todo_1' => [
			'fa' => 'صفحات مهم و پربازدید سایت خود (صفحه اصلی، نوشته‌ها، محصولات، سبد خرید، تماس و...) را در مرورگر باز کنید تا افزونه بتواند بهترین ترکیب را شناسایی کند.',
			'en' => 'Open the most important and most visited pages of your site (home, posts, products, cart, contact, etc.) in your browser so the plugin can identify the best combination.',
		],
		'todo_2' => [
			'fa' => 'بین این صفحات گشت بزنید تا شمارنده به ۲۰ / ۲۰ برسد (ترجیحاً در پنجره ناشناس، به‌عنوان بازدیدکننده).',
			'en' => 'Browse between these pages until the counter reaches 20 / 20 (preferably in a private window, as a visitor).',
		],
		'todo_3' => [
			'fa' => 'پس از انجام بهینه‌سازی، افزونه را غیرفعال و حذف کنید.',
			'en' => 'After the optimization is done, deactivate and delete the plugin.',
		],
		'repeat_title' => [
			'fa' => 'تکرار بهینه‌سازی (اختیاری)',
			'en' => 'Repeating the optimization (optional)',
		],
		'repeat_text' => [
			'fa' => 'در صورت تمایل می‌توانید این عملیات را مثلاً هر یک ماه تکرار کنید؛ به‌خصوص پس از نصب افزونه‌های جدید، تغییرات مهم در سایت، یا در سایت‌های پربازدید. در سایت‌های عادی معمولاً نیازی به این کار نیست.',
			'en' => 'If you like, you can repeat this process, for example once a month — especially after installing new plugins, after major site changes, or on high-traffic sites. For ordinary sites it is generally not necessary.',
		],
		'status_label' => [
			'fa' => 'وضعیت فرآیند:',
			'en' => 'Process status:',
		],
		'status_done' => [
			'fa' => 'تکمیل و اعمال شد. اکنون افزونه را غیرفعال و حذف کنید.',
			'en' => 'Completed and applied. You can now deactivate and delete the plugin.',
		],
		'status_running' => [
			'fa' => 'در حال رهگیری درخواست‌ها...',
			'en' => 'Tracking requests...',
		],
		'progress_label' => [
			'fa' => 'پیشرفت درخواست‌ها:',
			'en' => 'Request progress:',
		],
		'progress_suffix' => [
			'fa' => 'درخواست ثبت‌شده',
			'en' => 'requests recorded',
		],
		'before_label' => [
			'fa' => 'تنظیمات فعال قبل از اجرا:',
			'en' => 'Active options before:',
		],
		'after_label' => [
			'fa' => 'تنظیمات فعال بعد از پایان:',
			'en' => 'Active options after:',
		],
		'unit_options' => [
			'fa' => 'تنظیم',
			'en' => 'options',
		],
		'reset_button' => [
			'fa' => 'پاکسازی لاگ‌ها و شروع مجدد شمارش',
			'en' => 'Clear logs and restart counting',
		],
		'reset_notice' => [
			'fa' => 'لاگ‌ها پاک شد و شمارش از ابتدا آغاز شد.',
			'en' => 'Logs cleared and counting restarted.',
		],
		'forbidden' => [
			'fa' => 'دسترسی غیرمجاز.',
			'en' => 'Unauthorized access.',
		],
		'ad' => [
			'fa' => 'روکا - طراحی سایت حرفه‌ای با وردپرس، برنامه‌نویسی افزونه‌های وردپرس، برنامه‌نویسی وب با لاراول',
			'en' => 'ROKA - Professional WordPress website design, WordPress plugin development, Laravel web development',
		],
	];

	public function __construct() {
		// The roles option name depends on the table prefix ({prefix}user_roles).
		global $wpdb;
		$roles_key = $wpdb->get_blog_prefix() . 'user_roles';
		foreach ( $this->core_whitelist as $i => $name ) {
			if ( $name === 'wp_user_roles' ) {
				$this->core_whitelist[ $i ] = $roles_key;
			}
		}

		add_action( 'admin_menu', [ $this, 'register_admin_page' ] );
		add_action( 'admin_post_reset_options_tracker', [ $this, 'handle_reset_action' ] );

		if ( ! class_exists( 'SQLite3' ) ) {
			add_action( 'admin_notices', function() {
				echo '<div class="notice notice-error"><p>' . esc_html( $this->t( 'sqlite_missing' ) ) . '</p></div>';
			});
			return;
		}

		$done = get_option( self::DONE_OPTION );

		if ( $done ) {
			return;
		}

		if ( false === $done ) {
			// Created once per site, so later checks do not cost an extra query.
			add_option( self::DONE_OPTION, 0, '', true );
		}

		$this->request_id = uniqid( 'req_', true );

		// Snapshot at plugin load time: options already loaded (non-autoload)
		// before this plugin started tracking.
		$this->merge_preloaded_options();

		add_action( 'all', [ $this, 'track_actual_option_usage' ] );

		add_action( 'shutdown', [ $this, 'save_and_check' ] );
	}

	private function get_lang() {
		$locale = function_exists( 'get_user_locale' ) ? get_user_locale() : get_locale();
		$lang   = ( strpos( (string) $locale, 'fa' ) === 0 ) ? 'fa' : 'en';

		return apply_filters( 'roka_autoload_optimizer_lang', $lang );
	}

	private function t( $key ) {
		$lang = $this->get_lang();

		if ( ! isset( $this->strings[ $key ] ) ) {
			return $key;
		}

		return isset( $this->strings[ $key ][ $lang ] )
			? $this->strings[ $key ][ $lang ]
			: $this->strings[ $key ][ 'fa' ];
	}

	/**
	 * Per-site data folder inside the uploads directory.
	 *
	 * @return string Empty string if the uploads directory is not available.
	 */
	private static function get_data_dir() {
		$uploads = wp_upload_dir( null, false );

		if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
			return '';
		}

		return trailingslashit( $uploads['basedir'] ) . self::DATA_DIR;
	}

	/**
	 * Full path of the tracking database. The file name is random per site.
	 *
	 * @param bool $create Create the folder, its protection files and the name if missing.
	 * @return string Empty string if not available.
	 */
	private static function get_db_path( $create = false ) {
		$dir  = self::get_data_dir();
		$name = (string) get_option( self::DB_NAME_OPTION, '' );

		if ( $dir === '' ) {
			return '';
		}

		if ( $create ) {
			if ( ! wp_mkdir_p( $dir ) || ! self::protect_data_dir( $dir ) ) {
				return '';
			}

			if ( $name === '' ) {
				add_option( self::DB_NAME_OPTION, 'tracker-' . bin2hex( random_bytes( 16 ) ) . '.sqlite', '', true );
				$name = (string) get_option( self::DB_NAME_OPTION, '' );
			}
		}

		return $name === '' ? '' : $dir . '/' . basename( $name );
	}

	/**
	 * Blocks direct web access to the data folder (the random file name also
	 * protects servers that ignore .htaccess, such as Nginx).
	 */
	private static function protect_data_dir( $dir ) {
		$files = [
			'index.php' => "<?php\n// Silence is golden.\n",
			'.htaccess' => "<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tOrder deny,allow\n\tDeny from all\n</IfModule>\n",
		];

		foreach ( $files as $name => $content ) {
			$path = $dir . '/' . $name;

			if ( ! file_exists( $path ) && ( ! wp_is_writable( $dir ) || false === file_put_contents( $path, $content ) ) ) {
				return false;
			}
		}

		return true;
	}

	public static function delete_sqlite_files() {
		$db = self::get_db_path();

		if ( $db === '' ) {
			return;
		}

		foreach ( [ $db, $db . '-wal', $db . '-shm', $db . '-journal' ] as $file ) {
			if ( file_exists( $file ) ) {
				wp_delete_file( $file );
			}
		}
	}

	/** Removes every file and option of the current site. */
	private static function cleanup_site() {
		self::$stopped = true;

		self::delete_sqlite_files();

		$dir = self::get_data_dir();

		if ( $dir !== '' && is_dir( $dir ) ) {
			foreach ( [ 'index.php', '.htaccess' ] as $name ) {
				if ( file_exists( $dir . '/' . $name ) ) {
					wp_delete_file( $dir . '/' . $name );
				}
			}
			// Only succeeds if the folder is empty.
			@rmdir( $dir ); // phpcs:ignore
		}

		delete_option( self::DB_NAME_OPTION );
		delete_option( self::DONE_OPTION );
		delete_transient( self::REPORT_TRANSIENT );
	}

	public static function on_activate() {
		self::repair_transient_autoload();
	}

	public static function on_deactivate( $network_wide = false ) {
		if ( ! $network_wide || ! is_multisite() ) {
			self::cleanup_site();
			return;
		}

		foreach ( get_sites( [ 'fields' => 'ids', 'number' => 0 ] ) as $site_id ) {
			switch_to_blog( $site_id );
			self::cleanup_site();
			restore_current_blog();
		}
	}

	/**
	 * Transients with an expiration time must never be autoloaded, otherwise
	 * WordPress skips their expiration check. Restores autoload = 'no' for them.
	 */
	private static function repair_transient_autoload() {
		global $wpdb;

		foreach ( [ '_transient_', '_site_transient_' ] as $prefix ) {
			$timeout_prefix = $prefix . 'timeout_';

			$timeouts = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
					$wpdb->esc_like( $timeout_prefix ) . '%'
				)
			);

			foreach ( array_chunk( $timeouts, 200 ) as $chunk ) {
				$names = $chunk;
				foreach ( $chunk as $timeout_name ) {
					$names[] = $prefix . substr( $timeout_name, strlen( $timeout_prefix ) );
				}

				$placeholders = implode( ',', array_fill( 0, count( $names ), '%s' ) );
				$wpdb->query(
					$wpdb->prepare(
						"UPDATE {$wpdb->options} SET autoload = 'no' WHERE option_name IN ($placeholders)",
						$names
					)
				);
			}
		}

		wp_cache_delete( 'alloptions', 'options' );
	}

	/** Transients and the plugin's own state are never tracked or changed. */
	private function is_excluded_option( $name ) {
		return strpos( $name, '_transient_' ) === 0
			|| strpos( $name, '_site_transient_' ) === 0
			|| $name === self::DB_NAME_OPTION
			|| $name === self::DONE_OPTION;
	}

	private function close_and_delete_db() {

		if ( $this->db ) {
			try {
				$this->db->close();
			} catch ( Throwable $e ) {
				//
			}
			$this->db = null;
		}

		self::delete_sqlite_files();
	}

	private function init_db() {
		$path = self::get_db_path( true );

		if ( $path === '' ) {
			return false;
		}

		try {
			$this->db = new SQLite3( $path );
			$this->db->enableExceptions( true );
			$this->db->busyTimeout( 3000 );
			$this->db->exec( 'PRAGMA journal_mode = WAL;' );

			$this->db->exec( 'CREATE TABLE IF NOT EXISTS option_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, request_id TEXT, option_name TEXT)' );
			$this->db->exec( 'CREATE TABLE IF NOT EXISTS meta (key TEXT PRIMARY KEY, value INTEGER)' );

			$res = $this->db->querySingle( "SELECT value FROM meta WHERE key = 'request_count'" );
			if ( $res === null ) {
				$this->db->exec( "INSERT OR IGNORE INTO meta (key, value) VALUES ('request_count', 0)" );
			}
			return true;
		} catch ( Throwable $e ) {
			$this->db = null;
			return false;
		}
	}

	public function track_actual_option_usage( $tag ) {
		if ( strpos( $tag, 'pre_option_' ) === 0 ) {
			$option = substr( $tag, 11 );
			if ( $option !== '' && ! $this->is_excluded_option( $option ) ) {
				$this->current_options[ $option ] = true;
			}
		}
	}

	/**
	 * Detects options that were loaded individually (i.e. NOT through autoload)
	 * and are present in the object cache. These are options that were already
	 * requested before this plugin started tracking (or whose hook was missed),
	 * and each of them cost an extra DB query.
	 *
	 * Comparison logic:
	 *   loaded list           = keys of the 'options' cache group
	 *   autoload list         = keys of alloptions (what is already autoload)
	 *   extras (to be added)  = loaded list - autoload list - notoptions - transients
	 *
	 * Only works with the default (non-persistent) object cache; with a
	 * persistent cache (Redis/Memcached) the cache content is shared between
	 * requests and would pollute the statistics, so it is skipped.
	 *
	 * @return string[] option names
	 */
	private function detect_preloaded_non_autoload_options() {
		global $wp_object_cache;

		if ( function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() ) {
			return [];
		}

		if ( ! is_object( $wp_object_cache ) || ! property_exists( $wp_object_cache, 'cache' ) ) {
			return [];
		}

		try {
			$prop = new ReflectionProperty( $wp_object_cache, 'cache' );
			if ( PHP_VERSION_ID < 80100 ) {
				$prop->setAccessible( true ); // Not needed (and deprecated) on newer PHP.
			}
			$cache = $prop->getValue( $wp_object_cache );
		} catch ( Throwable $e ) {
			return [];
		}

		if ( empty( $cache['options'] ) || ! is_array( $cache['options'] ) ) {
			return [];
		}

		$prefix = is_multisite() ? get_current_blog_id() . ':' : '';
		$plen   = strlen( $prefix );

		$loaded = [];
		foreach ( array_keys( $cache['options'] ) as $key ) {
			$key = (string) $key;

			if ( $plen && strpos( $key, $prefix ) === 0 ) {
				$key = substr( $key, $plen );
			}

			$loaded[ $key ] = true;
		}

		$autoloaded = wp_load_alloptions();
		$notoptions = isset( $cache['options'][ $prefix . 'notoptions' ] ) && is_array( $cache['options'][ $prefix . 'notoptions' ] )
			? $cache['options'][ $prefix . 'notoptions' ]
			: [];

		$skip = [ 'alloptions' => true, 'notoptions' => true, 'alloptions_loaded' => true ];
		$extras = [];

		foreach ( array_keys( $loaded ) as $name ) {
			if ( $name === '' || isset( $skip[ $name ] ) ) {
				continue;
			}
			if ( isset( $autoloaded[ $name ] ) || isset( $notoptions[ $name ] ) ) {
				continue;
			}
			if ( $this->is_excluded_option( $name ) ) {
				continue;
			}
			$extras[] = $name;
		}

		return $extras;
	}

	private function merge_preloaded_options() {
		foreach ( $this->detect_preloaded_non_autoload_options() as $name ) {
			$this->current_options[ $name ] = true;
		}
	}

	public function save_and_check() {
		// Read from the database: another request may have finished meanwhile.
		if ( self::$stopped || $this->is_done_in_db() || ! $this->init_db() ) {
			return;
		}

		// Final comparison at the end of the request: catches everything that
		// was loaded outside autoload, including before this plugin was loaded.
		$this->merge_preloaded_options();

		try {
			$this->db->exec( 'BEGIN IMMEDIATE' );

			if ( ! empty( $this->current_options ) ) {
				$stmt = $this->db->prepare( 'INSERT INTO option_logs (request_id, option_name) VALUES (:rid, :opt)' );
				foreach ( array_keys( $this->current_options ) as $opt ) {
					$stmt->bindValue( ':rid', $this->request_id, SQLITE3_TEXT );
					$stmt->bindValue( ':opt', $opt, SQLITE3_TEXT );
					$stmt->execute();
				}
			}

			$this->db->exec( "UPDATE meta SET value = value + 1 WHERE key = 'request_count'" );
			$this->db->exec( 'COMMIT' );

			$count = (int) $this->db->querySingle( "SELECT value FROM meta WHERE key = 'request_count'" );

			if ( $count >= self::TARGET_REQUESTS ) {
				$this->optimize_wp_options_autoload();
				update_option( self::DONE_OPTION, 1, true );

				$this->close_and_delete_db();
			}
		} catch ( Throwable $e ) {
			if ( $this->db ) {
				try {
					@$this->db->exec( 'ROLLBACK' );
				} catch ( Throwable $rollback_error ) {
					// No transaction was active.
				}
			}
		}
	}

	private function is_done_in_db() {
		global $wpdb;

		return (bool) $wpdb->get_var(
			$wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::DONE_OPTION )
		);
	}

	private function count_active_autoload() {
		global $wpdb;

		$values = function_exists( 'wp_autoload_values_to_autoload' )
			? wp_autoload_values_to_autoload()
			: [ 'yes' ];

		$placeholders = implode( ',', array_fill( 0, count( $values ), '%s' ) );

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->options} WHERE autoload IN ($placeholders)",
				$values
			)
		);
	}

	private function optimize_wp_options_autoload() {
		global $wpdb;

		$sql = "SELECT option_name, COUNT(DISTINCT request_id) as freq
				FROM option_logs
				GROUP BY option_name
				HAVING freq >= 8";

		$results = $this->db->query( $sql );
		$candidates = [];

		if ( $results ) {
			while ( $row = $results->fetchArray( SQLITE3_ASSOC ) ) {
				if ( ! $this->is_excluded_option( $row['option_name'] ) ) {
					$candidates[ $row['option_name'] ] = (int) $row['freq'];
				}
			}
			$results->finalize();
		}

		foreach ( $this->core_whitelist as $core_opt ) {
			if ( ! isset( $candidates[ $core_opt ] ) ) {
				$candidates[ $core_opt ] = self::TARGET_REQUESTS;
			}
		}

		if ( empty( $candidates ) ) {
			return;
		}

		$candidate_keys = array_keys( $candidates );
		$placeholders   = implode( ',', array_fill( 0, count( $candidate_keys ), '%s' ) );

		$lengths = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT option_name, LENGTH(option_value) as byte_length
				 FROM {$wpdb->options}
				 WHERE option_name IN ($placeholders)",
				$candidate_keys
			),
			OBJECT_K
		);

		$approved_for_autoload = [];

		foreach ( $candidates as $option_name => $freq ) {
			if ( in_array( $option_name, $this->core_whitelist, true ) ) {
				$approved_for_autoload[] = $option_name;
				continue;
			}

			$size = isset( $lengths[ $option_name ] ) ? (int) $lengths[ $option_name ]->byte_length : 0;

			if ( $size < 102400 && $freq >= 8 ) {
				$approved_for_autoload[] = $option_name;
			}

			elseif ( $size >= 102400 && $size <= 307200 && $freq >= 16 ) {
				$approved_for_autoload[] = $option_name;
			}

		}

		$before = $this->count_active_autoload();

		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->options} SET autoload = 'no'
				 WHERE option_name NOT LIKE %s AND option_name NOT LIKE %s AND option_name NOT IN (%s, %s)",
				$wpdb->esc_like( '_transient_' ) . '%',
				$wpdb->esc_like( '_site_transient_' ) . '%',
				self::DB_NAME_OPTION,
				self::DONE_OPTION
			)
		);

		if ( ! empty( $approved_for_autoload ) ) {
			$approved_placeholders = implode( ',', array_fill( 0, count( $approved_for_autoload ), '%s' ) );
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->options} SET autoload = 'yes' WHERE option_name IN ($approved_placeholders)",
					$approved_for_autoload
				)
			);
		}

		// Also clears the 'alloptions' cache.
		self::repair_transient_autoload();

		$after = $this->count_active_autoload();

		set_transient(
			self::REPORT_TRANSIENT,
			[
				'before' => $before,
				'after'  => $after,
				'time'   => time(),
			],
			self::REPORT_TTL
		);
	}

	public function register_admin_page() {
		add_management_page(
			$this->t( 'page_title' ),
			$this->t( 'menu_title' ),
			'manage_options',
			'options-autoload-optimizer',
			[ $this, 'render_admin_page' ]
		);
	}

	public function render_admin_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$is_done = (bool) get_option( self::DONE_OPTION );
		$db_path = self::get_db_path();
		$count   = 0;
		$report  = get_transient( self::REPORT_TRANSIENT );
		$dir     = ( $this->get_lang() === 'fa' ) ? 'rtl' : 'ltr';
		$align   = ( $dir === 'rtl' ) ? 'right' : 'left';

		if ( $is_done ) {
			$count = self::TARGET_REQUESTS;
		} elseif ( class_exists( 'SQLite3' ) && $db_path !== '' && file_exists( $db_path ) ) {
			try {
				$db = new SQLite3( $db_path );
				$db->enableExceptions( true );
				$db->busyTimeout( 3000 );
				$count = (int) $db->querySingle( "SELECT value FROM meta WHERE key = 'request_count'" );
				$db->close();
			} catch ( Throwable $e ) {
				$count = 0;
			}
		}
		?>
		<div class="wrap" dir="<?php echo esc_attr( $dir ); ?>" style="text-align: <?php echo esc_attr( $align ); ?>;">
			<h1><?php echo esc_html( $this->t( 'page_title' ) ); ?></h1>

			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only. ?>
			<?php if ( isset( $_GET['status'] ) && 'reset' === sanitize_key( wp_unslash( $_GET['status'] ) ) ): ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $this->t( 'reset_notice' ) ); ?></p></div>
			<?php endif; ?>

			<p><?php echo esc_html( $this->t( 'intro' ) ); ?></p>

			<div style="max-width: 600px; background: #fff; border: 1px solid #c3c4c7; border-<?php echo esc_attr( $dir === 'rtl' ? 'right' : 'left' ); ?>: 4px solid #2271b1; padding: 4px 16px 8px; margin: 15px 0;">
				<h2 style="margin: 12px 0 8px;"><?php echo esc_html( $this->t( 'todo_title' ) ); ?></h2>
				<ol style="margin: 0 0 6px; padding-<?php echo esc_attr( $align ); ?>: 20px;">
					<li><?php echo esc_html( $this->t( 'todo_1' ) ); ?></li>
					<li><?php echo esc_html( $this->t( 'todo_2' ) ); ?></li>
					<li><strong><?php echo esc_html( $this->t( 'todo_3' ) ); ?></strong></li>
				</ol>
			</div>

			<table class="widefat" style="max-width: 600px;">
				<tbody>
					<tr>
						<td style="font-weight: bold; width: 220px;"><?php echo esc_html( $this->t( 'status_label' ) ); ?></td>
						<td>
							<?php if ( $is_done ): ?>
								<span style="color: #46b450; font-weight: bold;"><?php echo esc_html( $this->t( 'status_done' ) ); ?></span>
							<?php else: ?>
								<span style="color: #ffb900; font-weight: bold;"><?php echo esc_html( $this->t( 'status_running' ) ); ?></span>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<td style="font-weight: bold;"><?php echo esc_html( $this->t( 'progress_label' ) ); ?></td>
						<td><code dir="ltr"><?php echo esc_html( min( $count, self::TARGET_REQUESTS ) . ' / ' . self::TARGET_REQUESTS ); ?></code> <?php echo esc_html( $this->t( 'progress_suffix' ) ); ?></td>
					</tr>
					<?php if ( is_array( $report ) && isset( $report['before'], $report['after'] ) ): ?>
					<tr>
						<td style="font-weight: bold;"><?php echo esc_html( $this->t( 'before_label' ) ); ?></td>
						<td><code><?php echo esc_html( number_format_i18n( (int) $report['before'] ) ); ?></code> <?php echo esc_html( $this->t( 'unit_options' ) ); ?></td>
					</tr>
					<tr>
						<td style="font-weight: bold;"><?php echo esc_html( $this->t( 'after_label' ) ); ?></td>
						<td><code><?php echo esc_html( number_format_i18n( (int) $report['after'] ) ); ?></code> <?php echo esc_html( $this->t( 'unit_options' ) ); ?></td>
					</tr>
					<?php endif; ?>
				</tbody>
			</table>

			<div style="max-width: 600px; margin-top: 20px; color: #50575e;">
				<strong><?php echo esc_html( $this->t( 'repeat_title' ) ); ?></strong>
				<p style="margin-top: 4px;"><?php echo esc_html( $this->t( 'repeat_text' ) ); ?></p>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top: 20px;">
				<?php wp_nonce_field( 'reset_options_tracker_action', 'reset_nonce' ); ?>
				<input type="hidden" name="action" value="reset_options_tracker">
				<input type="submit" class="button button-primary" value="<?php echo esc_attr( $this->t( 'reset_button' ) ); ?>">
			</form>

			<p style="max-width: 600px; margin-top: 40px; padding-top: 10px; border-top: 1px solid #dcdcde; font-size: 12px; color: #787c82;">
				<a href="https://rokaweb.ir/" target="_blank" rel="noopener" style="color: inherit; text-decoration: none;"><?php echo esc_html( $this->t( 'ad' ) ); ?></a>
			</p>
		</div>
		<?php
	}

	public function handle_reset_action() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( $this->t( 'forbidden' ) ) );
		}

		check_admin_referer( 'reset_options_tracker_action', 'reset_nonce' );

		self::$stopped = true;
		self::delete_sqlite_files();
		update_option( self::DONE_OPTION, 0, true );

		wp_safe_redirect( add_query_arg( [ 'page' => 'options-autoload-optimizer', 'status' => 'reset' ], admin_url( 'tools.php' ) ) );
		exit;
	}
}

register_activation_hook( __FILE__, [ 'ROKA_Autoload_Optimizer', 'on_activate' ] );
register_deactivation_hook( __FILE__, [ 'ROKA_Autoload_Optimizer', 'on_deactivate' ] );

new ROKA_Autoload_Optimizer();