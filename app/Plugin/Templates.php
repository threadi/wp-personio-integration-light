<?php
/**
 * File to handle template-tasks of this plugin.
 *
 * @package personio-integration-light
 */

namespace PersonioIntegrationLight\Plugin;

// prevent direct access.
\defined( 'ABSPATH' ) || exit;

use PersonioIntegrationLight\Dependencies\easyTransientsForWordPress\Transients;
use PersonioIntegrationLight\Helper;
use PersonioIntegrationLight\PersonioIntegration\Position;
use PersonioIntegrationLight\PersonioIntegration\Positions;
use PersonioIntegrationLight\PersonioIntegration\PostTypes\PersonioPosition;
use PersonioIntegrationLight\PersonioIntegration\Taxonomies;
use PersonioIntegrationLight\PersonioIntegration\Widgets\Application_Button;
use PersonioIntegrationLight\PersonioIntegration\Widgets\Description;
use PersonioIntegrationLight\PersonioIntegration\Widgets\Details;
use WP_Error;
use WP_Post;
use WP_Term;

/**
 * Handler for templates.
 */
class Templates {
	/**
	 * Instance of this object.
	 *
	 * @var ?Templates
	 */
	private static ?Templates $instance = null;

	/**
	 * Constructor for this object.
	 */
	private function __construct() {}

	/**
	 * Prevent cloning of this object.
	 *
	 * @return void
	 */
	private function __clone() { }

	/**
	 * Return the instance of this Singleton object.
	 */
	public static function get_instance(): Templates {
		if ( \is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Initialize the templates.
	 *
	 * @return void
	 */
	public function init(): void {
		// check for changed templates.
		add_action( 'admin_init', array( $this, 'check_child_theme_templates' ) );

		// add the template hooks.
		add_filter( 'single_template', array( $this, 'get_single_template' ) );
		add_filter( 'archive_template', array( $this, 'get_archive_template' ) );

		// add content hooks.
		add_filter( 'the_content', array( $this, 'prepare_content_template' ) );
		add_filter( 'the_excerpt', array( $this, 'prepare_excerpt_template' ) );
		add_action( 'the_post', array( $this, 'update_post_object' ) );
		add_filter( 'the_title', array( $this, 'update_post_title' ), 10, 2 );
		add_filter( 'single_post_title', array( $this, 'update_post_title' ), 10, 2 );

		// our own hooks.
		add_action( 'personio_integration_get_title', array( $this, 'get_title_template' ), 10, 2 );
		add_action( 'personio_integration_get_excerpt', array( $this, 'get_excerpt' ), 10, 2 ); // @phpstan-ignore phpstanWP.hookCallback.actionReturnValue
		add_action( 'personio_integration_get_content', array( $this, 'get_content_template' ), 10, 2 ); // @phpstan-ignore return.void
		add_action( 'personio_integration_get_formular', array( $this, 'get_application_link_template' ), 10, 2 );
		add_action( 'personio_integration_get_filter', array( $this, 'get_filter_template' ), 10, 2 );
		add_filter( 'personio_integration_get_shortcode_attributes', array( $this, 'get_lowercase_attributes' ), 5 );
		add_filter( 'personio_integration_get_list_attributes', array( $this, 'filter_attributes_for_templates' ), 10, 2 );
		add_filter( 'personio_integration_get_list_attributes', array( $this, 'set_anchor' ) );
		add_filter( 'personio_integration_get_list_attributes', array( $this, 'set_link_to_anchor' ), 10, 2 );
		add_filter( 'personio_integration_light_position_get_classes', array( $this, 'get_classes_of_position' ) );
		add_filter( 'personio_integration_light_position_get_filter_classes', array( $this, 'get_classes_for_filter' ) );
		add_filter( 'personio_integration_light_term_get_classes', array( $this, 'get_classes_of_term' ) );
		add_filter( 'personio_integration_light_filter_url', array( $this, 'format_filter_url' ), 10, 2 );
		add_action( 'personio_integration_filter_pre', array( $this, 'extend_form_for_simple_permalinks' ) );
		add_action( 'personio_integration_get_template_before', array( $this, 'add_styles' ) );
		add_filter( 'personio_integration_show_content', array( $this, 'prevent_content_via_excerpt_loading' ) );
	}

	/**
	 * Return possible archive-templates.
	 *
	 * @return array<string,string>
	 */
	public function get_archive_templates(): array {
		$templates = array(
			'default' => __( 'Default', 'personio-integration-light' ),
			'listing' => __( 'Listings', 'personio-integration-light' ),
		);

		/**
		 * Filter the list of available templates for archive listings.
		 *
		 * @since 2.6.0 Available since 2.6.0
		 *
		 * @param array<string,string> $templates List of templates (filename => label).
		 */
		return apply_filters( 'personio_integration_templates_archive', $templates );
	}

	/**
	 * Return the path to a requested template if it exists.
	 *
	 * Also load the requested file if it is located in the /wp-content/themes/xy/personio-integration-light/ directory.
	 *
	 * @param string $template The template to use.
	 * @return string
	 */
	public function get_template( string $template ): string {
		// reject path traversal outright.
		if ( str_contains( $template, '..' ) ) {
			return '';
		}

		// check if the requested template exists in the theme.
		$theme_template = locate_template( trailingslashit( basename( \dirname( WP_PERSONIO_INTEGRATION_PLUGIN ) ) ) . $template );
		if ( $theme_template ) {
			return $theme_template;
		}

		// set the directory for the template to use.
		$directory = WP_PERSONIO_INTEGRATION_PLUGIN;

		/**
		 * Set the template directory.
		 *
		 * Defaults to our own plugin-directory.
		 *
		 * @since 1.0.0 Available since first release.
		 *
		 * @param string $directory The directory to use.
		 */
		$plugin_template = plugin_dir_path( apply_filters( 'personio_integration_set_template_directory', $directory ) ) . 'templates/' . $template;
		if ( file_exists( $plugin_template ) ) {
			return $plugin_template;
		}

		// return template from light-plugin.
		return plugin_dir_path( WP_PERSONIO_INTEGRATION_PLUGIN ) . 'templates/' . $template;
	}

	/**
	 * Check if the given template exists.
	 *
	 * @param string $template The searched template with a relative path to our plugin directory.
	 * @return bool
	 */
	public function has_template( string $template ): bool {
		// reject path traversal outright.
		if ( str_contains( $template, '..' ) ) {
			return false;
		}

		// check if the requested template exists in the theme.
		$theme_template = locate_template( trailingslashit( basename( \dirname( WP_PERSONIO_INTEGRATION_PLUGIN ) ) ) . $template );
		if ( $theme_template ) {
			return true;
		}

		// set the directory for the template to use.
		$directory = WP_PERSONIO_INTEGRATION_PLUGIN;

		/**
		 * Set the template directory.
		 *
		 * Defaults to our own plugin-directory.
		 *
		 * @since 1.0.0 Available since first release.
		 *
		 * @param string $directory The directory to use.
		 */
		$plugin_template = plugin_dir_path( apply_filters( 'personio_integration_set_template_directory', $directory ) ) . 'templates/' . $template;
		if ( file_exists( $plugin_template ) ) {
			return true;
		}

		// return template from light-plugin.
		return file_exists( plugin_dir_path( WP_PERSONIO_INTEGRATION_PLUGIN ) . 'templates/' . $template );
	}

	/**
	 * Get language-specific labels for content templates.
	 *
	 * This also defines the order of the templates in the backend and frontend.
	 *
	 * @return array<string,string>
	 */
	public function get_template_labels(): array {
		$templates = array(
			'title'    => esc_html__( 'Title', 'personio-integration-light' ),
			'excerpt'  => esc_html__( 'Details', 'personio-integration-light' ),
			'content'  => esc_html__( 'Description', 'personio-integration-light' ),
			'formular' => esc_html__( 'Option to apply', 'personio-integration-light' ),
		);

		/**
		 * Filter the list of available templates for content.
		 *
		 * @since 2.6.0 Available since 2.6.0
		 *
		 * @param array<string,string> $templates List of templates (filename => label).
		 */
		return apply_filters( 'personio_integration_admin_template_labels', $templates );
	}

	/**
	 * Change all attributes zu lowercase
	 *
	 * @param array<string,mixed> $values List of shortcode attributes.
	 * @return array<string,mixed>
	 */
	public function get_lowercase_attributes( array $values ): array {
		return array(
			'defaults'   => $values['defaults'],
			'settings'   => $values['settings'],
			'attributes' => array_change_key_case( $values['attributes'] ),
		);
	}

	/**
	 * Return the list of possible templates for job description.
	 *
	 * @return array<string,string>
	 * @noinspection PhpUnused
	 */
	public function get_jobdescription_templates(): array {
		$templates = array(
			'default' => __( 'Default', 'personio-integration-light' ),
			'list'    => __( 'As list', 'personio-integration-light' ),
		);

		/**
		 * Filter the list of available templates for job description.
		 *
		 * @since 2.6.0 Available since 2.6.0
		 *
		 * @param array<string,string> $templates List of templates (filename => label).
		 */
		return apply_filters( 'personio_integration_templates_jobdescription', $templates );
	}

	/**
	 * Return the list of possible templates for excerpts.
	 *
	 * @return array<string,string>
	 * @noinspection PhpUnused
	 */
	public function get_excerpts_templates(): array {
		$templates = array(
			'default' => __( 'Default', 'personio-integration-light' ),
			'list'    => __( 'As list', 'personio-integration-light' ),
		);

		/**
		 * Filter the list of available templates for excerpts.
		 *
		 * @since 3.0.0 Available since 3.0.0
		 *
		 * @param array<string,string> $templates List of templates (filename => label).
		 */
		return apply_filters( 'personio_integration_templates_excerpts', $templates );
	}

	/**
	 * Check for changed templates of our own plugin in the child-theme if one is used.
	 *
	 * @return void
	 */
	public function check_child_theme_templates(): void {
		// bail if it is not a child-theme.
		if ( ! is_child_theme() ) {
			Transients::get_instance()->get_transient_by_name( 'personio_integration_old_templates' )->delete();
			return;
		}

		// get path for child-theme-templates-directory and check its existence.
		$path = trailingslashit( get_stylesheet_directory() ) . 'personio-integration-light/';
		if ( ! file_exists( $path ) ) {
			Transients::get_instance()->get_transient_by_name( 'personio_integration_old_templates' )->delete();
			return;
		}

		// get all files from the child-theme-templates directory.
		$files = Helper::get_files_from_directory( $path );
		if ( empty( $files ) ) {
			Transients::get_instance()->get_transient_by_name( 'personio_integration_old_templates' )->delete();
			return;
		}

		// get the list of all templates in this plugin.
		$plugin_files = Helper::get_files_from_directory( Helper::get_plugin_path() . 'templates/' );

		// collect warnings.
		$warnings = array();

		// set headers to check.
		$headers = array(
			'version' => 'Version',
		);

		// check the files from child-theme and compare them with our own.
		foreach ( $files as $file ) {
			// bail if the file does not exist in our plugin.
			if ( ! isset( $plugin_files[ basename( $file ) ] ) ) {
				continue;
			}

			// get the file-version-data of the child-template-file.
			$file_data = get_file_data( $file, $headers );

			// bail if the version does not exist.
			if ( ! isset( $file_data['version'] ) ) {
				continue;
			}

			// if the version is empty, show a warning (aka: no setting found).
			if ( empty( $file_data['version'] ) ) {
				$warnings[] = $file;
			} elseif ( ! empty( $plugin_files[ basename( $file ) ] ) ) {
				// get data of the original template.
				$plugin_file_data = get_file_data( $plugin_files[ basename( $file ) ], $headers );

				// bail if no version is set in original.
				if ( ! isset( $plugin_file_data['version'] ) ) {
					continue;
				}

				// trigger warning for this file.
				if ( version_compare( $plugin_file_data['version'], $file_data['version'], '>' ) ) {
					$warnings[] = $file;
				}
			}
		}

		// get transients-object.
		$transients_obj = Transients::get_instance();

		if ( ! empty( $warnings ) ) {
			// generate html-list of the files.
			$html_list = '<ul>';
			foreach ( $warnings as $file ) {
				$html_list .= '<li>' . esc_html( basename( $file ) ) . '</li>';
			}
			$html_list .= '</ul>';

			// show a transient.
			$transient_obj = $transients_obj->add();
			$transient_obj->set_name( 'personio_integration_old_templates' );
			$transient_obj->set_message( __( '<strong>You are using a child theme that contains outdated Personio Integration Light template files.</strong> Please compare the following files in your child-theme with the one this plugin provides:', 'personio-integration-light' ) . $html_list . '<strong>' . __( 'Hints:', 'personio-integration-light' ) . '</strong><br>' . __( 'The version-number in the header of the files must match.', 'personio-integration-light' ) . '<br>' . __( 'If you have any questions about this, talk to the technical administrator of your website.', 'personio-integration-light' ) );
			$transient_obj->set_type( 'error' );
			$transient_obj->set_dismissible_days( 10 );
			$transient_obj->save();
		} else {
			$transients_obj->get_transient_by_name( 'personio_integration_old_templates' )->delete();
		}
	}

	/**
	 * Get the path to the single template.
	 *
	 * @param string $single_template The path to the single template.
	 * @return string
	 */
	public function get_single_template( string $single_template ): string {
		// get the actual post-ID.
		$post_id = get_the_ID();

		// bail if post-ID could not be loaded.
		if ( ! $post_id ) {
			return $single_template;
		}

		// get the post-type of the actual object.
		$post_type = get_post_type( $post_id );

		// bail if post-type could not be loaded.
		if ( ! \is_string( $post_type ) ) {
			return $single_template;
		}

		// bail if this is not our cpt.
		if ( PersonioPosition::get_instance()->get_name() !== $post_type ) {
			return $single_template;
		}

		$false = false;
		/**
		 * Decide whether to use our own template (false) or not (true).
		 *
		 * @since 3.0.0 Available since 3.0.0.
		 *
		 * @param bool $false Return true if our own single template should not be used.
		 * @param string $single_template The single template, which will be used instead.
		 * @noinspection PhpConditionAlreadyCheckedInspection
		 */
		if ( apply_filters( 'personio_integration_load_single_template', $false, $single_template ) ) {
			return $single_template;
		}

		// return the single template of our own plugin.
		return $this->get_template( 'single-personioposition.php' );
	}

	/**
	 * Get the path to the archive template.
	 *
	 * @param string $archive_template The path to the archive template.
	 * @return string
	 */
	public function get_archive_template( string $archive_template ): string {
		// get the actual post-ID.
		$post_id = get_the_ID();

		// bail if post-ID could not be loaded.
		if ( ! $post_id ) {
			return $archive_template;
		}

		// get post-type of an actual object.
		$post_type = get_post_type( $post_id );

		// bail if post-type could not be loaded.
		if ( ! \is_string( $post_type ) ) {
			return $archive_template;
		}

		// bail if this is not our cpt.
		if ( PersonioPosition::get_instance()->get_name() !== $post_type ) {
			return $archive_template;
		}

		$false = false;
		/**
		 * Decide whether to use our own archive template (false) or not (true).
		 *
		 * @since 3.0.0 Available since 3.0.0.
		 *
		 * @param bool $false Return true if our own archive template should not be used.
		 * @param string $archive_template The archive template, which will be used instead.
		 * @noinspection PhpConditionAlreadyCheckedInspection
		 */
		if ( apply_filters( 'personio_integration_load_archive_template', $false, $archive_template ) ) {
			return $archive_template;
		}

		// return our own archive template.
		$template = $this->get_template( 'archive-' . PersonioPosition::get_instance()->get_name() . '.php' );

		// backwards compatibility for theme overrides which still use wp_kses_post() for the archive output.
		// Only active while rendering this archive, never on requests which save user content.
		if ( ! str_starts_with( wp_normalize_path( $template ), wp_normalize_path( Helper::get_plugin_path() ) ) ) {
			add_filter( 'wp_kses_allowed_html', array( $this, 'add_kses_html_for_theme_override' ), 10, 2 );
		}

		return $template;
	}

	/**
	 * Change the output of "post_content" for the custom post-type of this plugin.
	 *
	 * @param string $content The content.
	 *
	 * @return string
	 */
	public function prepare_content_template( string $content ): string {
		// get the actual post-ID.
		$post_id = get_the_ID();

		// bail if post-ID could not be loaded.
		if ( ! $post_id ) {
			return $content;
		}

		// get post-type of an actual object.
		$post_type = get_post_type( $post_id );

		// bail if post-type could not be loaded.
		if ( ! \is_string( $post_type ) ) {
			return $content;
		}

		// bail if this is not our cpt.
		if ( PersonioPosition::get_instance()->get_name() !== $post_type ) {
			return $content;
		}

		$true = true;
		/**
		 * Filter whether the content template should be used (false) or not (true).
		 *
		 * @param bool $true False if the content template should not be used.
		 * @noinspection PhpConditionAlreadyCheckedInspection
		 */
		if ( ! apply_filters( 'personio_integration_show_content', $true ) ) {
			return $content;
		}

		/**
		 * Set arguments to load content of this position via the shortcode-function.
		 */
		$arguments = array(
			'personioid' => get_post_meta( $post_id, WP_PERSONIO_INTEGRATION_MAIN_CPT_PM_PID, true ),
		);
		return wp_kses_post( \PersonioIntegrationLight\PersonioIntegration\Widgets\Single::get_instance()->render( $arguments ) );
	}

	/**
	 * Change the output of "post_content" for the custom post-type of this plugin.
	 *
	 * @param string $content The content.
	 *
	 * @return string
	 */
	public function prepare_excerpt_template( string $content ): string {
		// get the actual post-ID.
		$post_id = get_the_ID();

		// bail if post-ID could not be loaded.
		if ( ! $post_id ) {
			return $content;
		}

		// get post-type of the actual object.
		$post_type = get_post_type( $post_id );

		// bail if post-type could not be loaded.
		if ( ! \is_string( $post_type ) ) {
			return $content;
		}

		// bail if this is not our cpt.
		if ( PersonioPosition::get_instance()->get_name() !== $post_type ) {
			return $content;
		}

		// get position as the object.
		$position_obj = Positions::get_instance()->get_position( $post_id );

		// return the excerpt-template.
		return $this->get_excerpt( $position_obj, PersonioPosition::get_instance()->get_single_shortcode_attributes( array() ), true );
	}

	/**
	 * Return the position title for the list.
	 *
	 * @param Position            $position   The position as an object.
	 * @param array<string,mixed> $attributes The attributes.
	 *
	 * @return void
	 * @noinspection PhpUnusedParameterInspection
	 **/
	public function get_title_template( Position $position, array $attributes ): void {
		// set the header-size (h1 for the single, h2 for the list).
		$heading_size = '2';

		if ( is_single() ) {
			$heading_size = '1';
		}

		// and h3 if the list is grouped.
		if ( ! empty( $attributes['groupby'] ) ) {
			$heading_size = '3';
		}

		/**
		 * Filter the heading size.
		 *
		 * @since 3.0.0 Available since 3.0.0.
		 *
		 * @param string $heading_size The heading size.
		 * @param Position $position The object of the requested position.
		 * @param array $attributes List of attributes.
		 */
		$heading_size = apply_filters( 'personio_integration_title_size', $heading_size, $position, $attributes );

		// output for not linked title.
		if ( false !== $attributes['donotlink'] ) {
			include $this->get_template( 'parts/part-title.php' );
		} else {
			include $this->get_template( 'parts/part-title-linked.php' );
		}
	}

	/**
	 * Get or return the position details as excerpt via the template.
	 *
	 * @param Position            $position   The position as an object.
	 * @param array<string,mixed> $attributes The attributes.
	 * @param bool                $use_return True if this function should return and not echo for output.
	 *
	 * @return string
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function get_excerpt( Position $position, array $attributes, bool $use_return = false ): string {
		$content = Details::get_instance()->render( $attributes );
		if ( $use_return ) {
			return $content;
		}
		echo wp_kses_post( $content );
		return '';
	}

	/**
	 * Return the position application-link-button for the list.
	 *
	 * @param Position            $position The position as an object.
	 * @param array<string,mixed> $attributes The attributes.
	 *
	 * @return void
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function get_application_link_template( Position $position, array $attributes ): void {
		echo wp_kses_post( Application_Button::get_instance()->render( $attributes ) );
	}

	/**
	 * Update each post-object with the language-specific texts of a position.
	 *
	 * @param WP_Post $post The post as an object.
	 * @return void
	 * @noinspection PhpUnused
	 */
	public function update_post_object( WP_Post $post ): void {
		// bail if post-type does not match.
		if ( PersonioPosition::get_instance()->get_name() !== $post->post_type ) {
			return;
		}

		// get the post-ID.
		$post_id = get_the_ID();

		// bail if not post-ID is given.
		if ( ! $post_id ) {
			return;
		}

		// get positions object.
		$positions_object = Positions::get_instance();

		// get the position as an object.
		$position_object = $positions_object->get_position( $post_id );

		// set language to output language-specific content of the position.
		$position_object->set_lang( Languages::get_instance()->get_main_language() );
	}

	/**
	 * Set the position title in the actual language.
	 *
	 * Necessary primary for FSE themes.
	 *
	 * Hint: according to @source https://developer.wordpress.org/reference/hooks/the_title/ the 2nd parameter should be int.
	 * Reality is that other plugins use here all but not int ...
	 *
	 * @param string                  $post_title The title.
	 * @param string|int|WP_Post|null $post_id The post-ID.
	 *
	 * @return string
	 */
	public function update_post_title( string $post_title, string|int|WP_Post|null $post_id = 0 ): string {
		// bail if this is not our cpt.
		if ( PersonioPosition::get_instance()->get_name() !== get_post_type( $post_id ) ) { // @phpstan-ignore argument.type
			return $post_title;
		}

		// get the post-ID as int if it is a string.
		if ( \is_string( $post_id ) ) {
			$post_id = absint( $post_id );
		}

		// get the post-ID from the object.
		if ( $post_id instanceof WP_Post ) {
			$post_id = $post_id->ID;
		}

		// get the position object.
		$position_obj = Positions::get_instance()->get_position( absint( $post_id ) );

		// bail if the position is not valid.
		if ( ! $position_obj->is_valid() ) {
			return $post_title;
		}

		// return the resulting title.
		return $position_obj->get_title();
	}

	/**
	 * Show a filter in the frontend restricted to positions, which are visible in the list.
	 *
	 * @param string              $filter     Name of the filter (taxonomy-slug).
	 * @param array<string,mixed> $attributes List of attributes for the filter.
	 *
	 * @return void
	 */
	public function get_filter_template( string $filter, array $attributes ): void {
		// bail if no filtertype is set or not a string.
		if ( empty( $attributes['filtertype'] ) || ! \is_string( $attributes['filtertype'] ) ) {
			return;
		}

		// bail if the given filtertype is not supported.
		if ( empty( Helper::get_filter_types()[ $attributes['filtertype'] ] ) ) {
			return;
		}

		$taxonomy_to_use = '';
		$term_ids        = array();

		// set anchor used by classic themes.
		$attributes                   = $this->set_anchor( $attributes );
		$attributes['link_to_anchor'] = $attributes['anchor'];

		// get the terms we want to use in filter-output.
		foreach ( Taxonomies::get_instance()->get_taxonomies() as $taxonomy_name => $taxonomy ) {
			if ( $filter === $taxonomy['slug'] && 1 === absint( $taxonomy['useInFilter'] ) ) {
				$taxonomy_to_use = $taxonomy_name;
				$terms           = get_terms( array( 'taxonomy' => $taxonomy_name ) );
				if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) {
					foreach ( $terms as $term ) {
						if ( $term->count > 0 ) {
							$term_ids[] = $term->term_id;
						}
					}
				}
			}
		}

		/**
		 * Filter whether we found a taxonomy to use for the filter.
		 *
		 * @since 5.1.0 Available since 5.1.0.
		 * @param string $taxonomy_to_use The taxonomy to use for the filter.
		 * @param string $filter The filter slug.
		 * @param array $attributes List of attributes for the filter.
		 */
		$taxonomy_to_use = apply_filters( 'personio_integration_light_filter_taxonomy_to_use', $taxonomy_to_use, $filter, $attributes );

		// bail if no taxonomy was found.
		if ( '' === $taxonomy_to_use ) {
			return;
		}

		// get the term object of the calculated term IDs on this taxonomy.
		$terms = get_terms(
			array(
				'taxonomy' => $taxonomy_to_use,
				'include'  => $term_ids,
			)
		);

		/**
		 * Filter the terms to use in filters.
		 *
		 * @since 4.2.4 Available since 4.2.4.
		 * @param array<int,WP_Term>|WP_Error $terms List of terms.
		 * @param string $taxonomy_to_use The taxonomy of these terms to use for the filter.
		 */
		$terms = apply_filters( 'personio_integration_light_filter_terms', $terms, $taxonomy_to_use );

		// bail if no terms are collected.
		if ( empty( $terms ) || $terms instanceof WP_Error ) {
			return;
		}

		// get the value.
		$value = 0;
		// -> if user sets filter in frontend.
		if ( ! empty( $GLOBALS['wp']->query_vars['personiofilter'] ) && ! empty( $GLOBALS['wp']->query_vars['personiofilter'][ $filter ] ) ) {
			$value = sanitize_text_field( wp_unslash( $GLOBALS['wp']->query_vars['personiofilter'][ $filter ] ) );
			if ( filter_var( $value, FILTER_VALIDATE_INT ) ) {
				$value = absint( $value );
			}
		}

		// get name.
		$filtername = Taxonomies::get_instance()->get_taxonomy_label( $taxonomy_to_use )['name'];

		// get url.
		$page_url = Helper::get_current_url();

		// output of filter.
		include $this->get_template( 'parts/term-filter-' . $attributes['filtertype'] . '.php' );
	}

	/**
	 * Output the content with the configured template.
	 *
	 * @param Position            $position   The position as an object.
	 * @param array<string,mixed> $attributes The attributes used for output the template.
	 *
	 * @return void
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function get_content_template( Position $position, array $attributes ): void {
		echo wp_kses_post( Description::get_instance()->render( $attributes ) );
	}

	/**
	 * Return the content with the configured template.
	 *
	 * @param Position            $position   The position as an object.
	 * @param array<string,mixed> $attributes The attributes used for output the template.
	 *
	 * @return string
	 * @noinspection PhpUnusedParameterInspection
	 * @noinspection PhpArrayWriteIsNotUsedInspection
	 */
	public function get_direct_content_template( Position $position, array $attributes ): string {
		// bail if the position has no content.
		if ( empty( $position->get_content_as_array() ) ) {
			return '';
		}

		// use an old template if it exists.
		$template_file = 'parts/properties-content.php';

		// if the old template does not exist, use the one we configured.
		if ( ! $this->has_template( $template_file ) ) {
			// get the configured template if none has been set for this output.
			if ( empty( $attributes['jobdescription_template'] ) ) {
				$template = get_option( is_singular() ? 'personioIntegrationTemplateJobDescription' : 'personioIntegrationTemplateListingContentTemplate' );
			} else {
				$template = $this->get_valid_template_name( $attributes['jobdescription_template'], 'parts/jobdescription' );
			}
			$template_file = 'parts/jobdescription/' . $template . '.php';
		}

		if ( ! isset( $attributes['classes'] ) ) {
			$attributes['classes'] = '';
		}

		// get the template and return it.
		ob_start();
		include $this->get_template( $template_file );
		$content = ob_get_clean();

		if ( ! $content ) {
			return '';
		}

		return $content;
	}

	/**
	 * Return the allowed HTML for the output of our own templates, including the filter form.
	 *
	 * Hint: this is only used for our own output and does not change the global "post" context,
	 * which is also used to filter user content on saving.
	 *
	 * @return array<string,array<string,bool>>
	 */
	public function get_allowed_html(): array {
		$allowed_tags = wp_kses_allowed_html( 'post' );

		$allowed_tags['form']   = array_merge(
			$allowed_tags['form'] ?? array(),
			array(
				'action' => true,
				'method' => true,
				'class'  => true,
				'id'     => true,
			)
		);
		$allowed_tags['select'] = array_merge(
			$allowed_tags['select'] ?? array(),
			array(
				'class' => true,
				'id'    => true,
				'name'  => true,
			)
		);
		$allowed_tags['option'] = array_merge(
			$allowed_tags['option'] ?? array(),
			array(
				'class'    => true,
				'id'       => true,
				'selected' => true,
				'value'    => true,
			)
		);
		$allowed_tags['input']  = array_merge(
			$allowed_tags['input'] ?? array(),
			array(
				'class'       => true,
				'id'          => true,
				'name'        => true,
				'type'        => true,
				'value'       => true,
				'placeholder' => true,
			)
		);

		/**
		 * Filter the allowed HTML for the output of Personio templates.
		 *
		 * @since 6.0.0 Available since 6.0.0.
		 *
		 * @param array<string,array<string,bool>> $allowed_tags List of allowed tags with their attributes.
		 */
		return apply_filters( 'personio_integration_light_allowed_html', $allowed_tags );
	}

	/**
	 * Set attributes for output with the help of attributes from the used PageBuilder.
	 *
	 * @param array<string,mixed> $attributes List of pre-filtered attributes.
	 * @param array<string,mixed> $attributes_set_by_pagebuilder List of unfiltered attributes, set by used pagebuilder.
	 *
	 * @return array<string,mixed>
	 */
	public function filter_attributes_for_templates( array $attributes, array $attributes_set_by_pagebuilder ): array {
		if ( ! isset( $attributes['lang'] ) ) {
			$attributes['lang'] = Languages::get_instance()->get_current_lang();
		}
		if ( isset( $attributes_set_by_pagebuilder['jobdescription_template'] ) ) {
			$attributes['jobdescription_template'] = $attributes_set_by_pagebuilder['jobdescription_template'];
		}
		if ( ! isset( $attributes['classes'] ) ) {
			$attributes['classes'] = '';
		}
		return $attributes;
	}

	/**
	 * Create a list of classes as a string from properties of the given position.
	 *
	 * @param Position $position_obj The position as an object.
	 *
	 * @return string
	 */
	public function get_classes_of_position( Position $position_obj ): string {
		$css_classes = array();

		// add the ID.
		$css_classes[] = 'post-' . $position_obj->get_id();

		// add our cpt.
		$css_classes[] = PersonioPosition::get_instance()->get_name();
		$css_classes[] = 'type-' . PersonioPosition::get_instance()->get_name();

		// add the post-status.
		$css_classes[] = 'status-' . get_post_status( $position_obj->get_id() );

		// add taxonomies.
		foreach ( Taxonomies::get_instance()->get_taxonomies() as $taxonomy_name => $taxonomy ) {
			// get the values of this position for this taxonomy.
			$terms = $position_obj->get_terms_by_field( $taxonomy_name );

			// bail if no values returned.
			if ( empty( $terms ) ) {
				continue;
			}

			// add each value to the list.
			foreach ( $terms as $term ) {
				$css_classes[] = 'taxonomy-' . sanitize_html_class( $taxonomy['slug'] );
				$css_classes[] = 'term-' . sanitize_html_class( $taxonomy['slug'] ) . '-' . sanitize_html_class( str_replace( '_', '-', $term->slug ) );
				$css_classes[] = 'term-' . sanitize_html_class( str_replace( '_', '-', $term->slug ) );
			}
		}

		// add the container class.
		$css_classes[] = 'container';

		/**
		 * Filter the class list to a single position.
		 *
		 * @since 4.0.0 Available since 4.0.0.
		 * @param array<int,string> $css_classes List of classes.
		 * @param Position $position_obj Position as an object.
		 */
		$css_classes = apply_filters( 'personio_integration_light_position_classes', $css_classes, $position_obj );

		// return the list of classes as string.
		return implode( ' ', $css_classes );
	}

	/**
	 * Create a list of classes as a string from the properties of the filter.
	 *
	 * @param string $classes List of classes.
	 *
	 * @return string
	 */
	public function get_classes_for_filter( string $classes ): string {
		// add our own classes.
		$css_classes   = array();
		$css_classes[] = 'container';

		/**
		 * Filter the class list for the filter.
		 *
		 * @since 5.2.0 Available since 5.2.0.
		 * @param array<int,string> $css_classes List of classes.
		 */
		$css_classes = apply_filters( 'personio_integration_light_position_filter_classes', $css_classes );

		$css_classes_string = implode( ' ', $css_classes );
		if ( ! empty( $css_classes_string ) && ! empty( $classes ) ) {
			$css_classes_string = ' ' . $css_classes_string;
		}

		// return the resulting list of classes.
		return $classes . $css_classes_string;
	}

	/**
	 * Get classes of terms.
	 *
	 * @param WP_Term $term The term.
	 *
	 * @return string
	 */
	public function get_classes_of_term( WP_Term $term ): string {
		// define list.
		$css_classes = array();

		// add the slug.
		$css_classes[] = 'term-' . sanitize_html_class( str_replace( '_', '-', $term->slug ) );

		// add the taxonomy.
		$css_classes[] = 'taxonomy-' . sanitize_html_class( $term->taxonomy );

		/**
		 * Filter the class list of a term.
		 *
		 * @since 4.0.0 Available since 4.0.0.
		 * @param array $css_classes List of classes.
		 * @param WP_Term $term The term object.
		 */
		$css_classes = apply_filters( 'personio_integration_light_term_classes', $css_classes, $term );

		// return the resulting list of classes as string.
		return implode( ' ', $css_classes );
	}

	/**
	 * Format the filter URL.
	 *
	 * @param string      $url    The URL.
	 * @param string|null $anchor The anchor.
	 *
	 * @return string
	 */
	public function format_filter_url( string $url, string|null $anchor ): string {
		// bail if anchor is null.
		if ( \is_null( $anchor ) ) {
			return $url;
		}

		// bail if anchor is empty.
		if ( empty( $anchor ) ) {
			return $url;
		}

		// return URL with an anchor.
		return $url . '#' . $anchor;
	}

	/**
	 * Set anchor value for output.
	 *
	 * @param array<string,mixed> $attributes List of pre-filtered attributes.
	 *
	 * @return array<string,mixed>
	 */
	public function set_anchor( array $attributes ): array {
		// bail if anchor is already set.
		if ( ! empty( $attributes['anchor'] ) ) {
			return $attributes;
		}

		// bail if no filter is set.
		if ( empty( $attributes['filter'] ) ) {
			return $attributes;
		}

		// get JSON of the filter.
		$filter_json = wp_json_encode( $attributes['filter'] );

		// bail if JSON could not be generated.
		if ( ! $filter_json ) {
			return $attributes;
		}

		// add the default value.
		$attributes['anchor'] = 'pif' . md5( $filter_json );

		// return the resulting attributes.
		return $attributes;
	}

	/**
	 * Set link_to_anchor value for output.
	 *
	 * @param array<string,mixed> $attributes List of pre-filtered attributes.
	 * @param array<string,mixed> $attributes_set_by_pagebuilder List if attributes set by the page builder.
	 *
	 * @return array<string,mixed>
	 */
	public function set_link_to_anchor( array $attributes, array $attributes_set_by_pagebuilder ): array {
		// bail if link_to_anchor is already set.
		if ( ! empty( $attributes['link_to_anchor'] ) ) {
			return $attributes;
		}

		// use link_to_anchor set by pagebuilder.
		if ( ! empty( $attributes_set_by_pagebuilder['link_to_anchor'] ) ) {
			$attributes['link_to_anchor'] = $attributes_set_by_pagebuilder['link_to_anchor'];
			return $attributes;
		}

		// bail if no filter is set.
		if ( empty( $attributes['filter'] ) ) {
			return $attributes;
		}

		// get JSON of filter configuration.
		$json = wp_json_encode( $attributes['filter'] );

		// bail if JSON could not be created.
		if ( ! $json ) {
			return $attributes;
		}

		// add the default value.
		$attributes['link_to_anchor'] = 'pif' . md5( $json );

		// return the resulting attributes.
		return $attributes;
	}

	/**
	 * Extend the form if the project is using simple permalinks.
	 *
	 * @return void
	 */
	public function extend_form_for_simple_permalinks(): void {
		// bail if simple permalinks are not used.
		if ( ! empty( get_option( 'permalink_structure' ) ) ) {
			return;
		}

		// add the current page ID as field.
		?><input type="hidden" name="page_id" value="<?php echo absint( get_queried_object_id() ); ?>">
		<?php
	}

	/**
	 * Add custom widget styles depending on the theme type:
	 * - add via wp block-library-handle for block themes
	 * - add via the custom handle for all other themes
	 *
	 * @param array<string,mixed> $attributes List of attributes.
	 *
	 * @return void
	 */
	public function add_styles( array $attributes ): void {
		// bail if styles are not set.
		if ( empty( $attributes['styles'] ) || ! \is_string( $attributes['styles'] ) ) {
			return;
		}

		// prevent breaking out of the <style> element: CSS never needs "<".
		$styles = str_replace( '<', '', wp_strip_all_tags( $attributes['styles'] ) );

		// if this is a block theme, add styles the modern way.
		if ( Helper::theme_is_fse_theme() && ! Helper::is_rest_request() ) {
			// show these styles the modern way.
			wp_add_inline_style( 'wp-block-library', $styles );

			// and do nothing more.
			return;
		}

		// show this styles the classic way.
		wp_register_style( 'personio-integration-generated-styles', false, array(), WP_PERSONIO_INTEGRATION_VERSION, 'all' );
		wp_enqueue_style( 'personio-integration-generated-styles' );
		wp_add_inline_style( 'personio-integration-generated-styles', $styles );
	}

	/**
	 * Prevent loading of our own content via excerpt-filter.
	 *
	 * @return bool
	 */
	public function prevent_content_via_excerpt_loading(): bool {
		return ! doing_filter( 'get_the_excerpt' );
	}

	/**
	 * Extend the "post" context only while rendering a theme override of our archive template.
	 *
	 * @deprecated 6.0.0 Theme overrides should use wp_kses() with Templates::get_allowed_html().
	 *
	 * @param array<string,array<string,bool>> $allowed_tags The allowed tags.
	 * @param string|array<mixed>              $context The context.
	 *
	 * @return array<string,array<string,bool>>
	 */
	public function add_kses_html_for_theme_override( array $allowed_tags, string|array $context ): array {
		if ( 'post' !== $context ) {
			return $allowed_tags;
		}
		return array_merge( $allowed_tags, array_intersect_key( $this->get_allowed_html(), array_flip( array( 'form', 'select', 'option', 'input' ) ) ) );
	}

	/**
	 * Return the given template name if it is a valid template in the given folder, otherwise the default.
	 *
	 * @param mixed  $name    The template name, e.g. from block or shortcode attributes.
	 * @param string $folder  The folder below templates/, e.g. "parts/jobdescription".
	 * @param string $default_name The default template name.
	 *
	 * @return string
	 */
	public function get_valid_template_name( mixed $name, string $folder, string $default_name = 'default' ): string {
		// only simple names: letters, numbers, "-" and "_" (no paths).
		if ( ! \is_string( $name ) || ! preg_match( '/^[a-z0-9_-]+$/iD', $name ) ) {
			return $default_name;
		}

		// the template file must exist (in the theme, the plugin or via filter).
		return $this->has_template( $folder . '/' . $name . '.php' ) ? $name : $default_name;
	}
}
