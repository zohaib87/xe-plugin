<?php
/**
 * Base Module
 *
 * @package  Xe Plugin
 */

namespace Xe_Plugin\Modules;

abstract class BaseModule {

  /**
   * Nonce
   *
   * @var string
   */
  protected $nonce = '';

  /**
   * Nonce action
   *
   * @var string
   */
  protected $nonce_action = '';

  /**
   * Custom post type
   *
   * @var string
   */
  public $post_type = '';

  /**
   * Endpoint
   *
   * @var string
   */
  public $endpoint = '';

  /**
   * Action
   *
   * @var string
   */
  public $action;

  /**
   * ID
   *
   * @var int
   */
  public $id;

  /**
   * Page number
   *
   * @var int
   */
  public $page_no;

  /**
   * Posts per page
   *
   * @var int
   */
  public $per_page = 20;

  /**
   * Constructor
   */
  public function __construct() {

    $this->action = _xe_plugin()->endpoints()->get_action();
    $this->id = _xe_plugin()->endpoints()->get_id();
    $this->page_no = max( 1, absint( _xe_plugin()->endpoints()->get_id() ) );

  }

  /**
   * Get all posts for archive
   *
   * @param array $args
   *
   * @return \WP_Query
   */
  public function archive( array $args = array() ): \WP_Query {

    $default = array(
      'post_type' => $this->post_type,
      'posts_per_page' => $this->per_page,
      'paged' => $this->page_no,
      'post_status' => $this->action == 'trash' ? 'trash' : 'publish',
    );

    $args = wp_parse_args( $args, $default );
    $search = sanitize_text_field( wp_unslash( $_GET['search'] ?? '' ) );

    if ( $search ) {

      $args['_xe_plugin_search'] = $search;

      add_filter( 'posts_join', [ $this, 'search_join' ], 10, 2 );
      add_filter( 'posts_where', [ $this, 'search_where' ], 10, 2 );
      add_filter( 'posts_groupby', [ $this, 'search_groupby' ], 10, 2 );

    }

    $query = new \WP_Query( $args );

    if ( $search ) {

      remove_filter( 'posts_join', [ $this, 'search_join' ], 10 );
      remove_filter( 'posts_where', [ $this, 'search_where' ], 10 );
      remove_filter( 'posts_groupby', [ $this, 'search_groupby' ], 10 );

    }

    return $query;

  }

  /**
   * Get single post.
   *
   * @param int $id Post ID.
   *
   * @return \WP_Post|null
   */
  public function get( int $id ): ?\WP_Post {

    $post = get_post( $id );

    if ( ! $post || $this->post_type !== $post->post_type ) {
      return null;
    }

    return $post;

  }

  /**
   * Verify request nonce.
   *
   * @return bool
   */
  protected function is_valid_request(): bool {

    if ( ! isset( $_POST[ $this->nonce ] ) || empty( $_POST[ $this->nonce ] ) ) {
      return false;
    }

    if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ $this->nonce ] ) ), $this->nonce_action ) ) {
      return false;
    }

    return true;

  }

  /**
   * Save post
   *
   * @return void
   */
  public function save() {
  }

  /**
   * Trash ticket
   *
   * @param int $id
   *
   * @return void
   */
  protected function trash( $id ) {

    $post = $this->get( $id );

    if ( ! $post ) {
      return false;
    }

    wp_trash_post( $id );

    set_transient( '_xe_plugin_alert', 'trashed', 30 );

    wp_safe_redirect( _xe_plugin()->endpoints()->get_current_url() );
    exit;

  }

  /**
   * Restore ticket
   *
   * @param int $id
   *
   * @return void
   */
  protected function restore( $id ) {

    $post = get_post( $id );

    if ( ! $post || 'trash' !== $post->post_status ) {
      return false;
    }

    wp_untrash_post( $id );

    wp_update_post( [
      'ID' => $id,
      'post_status' => 'publish',
    ] );

    set_transient( '_xe_plugin_alert', 'restored', 30 );

    wp_safe_redirect( _xe_plugin()->endpoints()->get_current_url() );
    exit;

  }

  protected function delete( $id ) {

    $post = get_post( $id );

    if ( ! $post ) {
      return false;
    }

    do_action( '_xe_plugin_before_delete_post', $id, $post );

    wp_delete_post( $id, true );

    set_transient( '_xe_plugin_alert', 'deleted', 30 );

    wp_safe_redirect( _xe_plugin()->endpoints()->get_current_url() );
    exit;

  }

  /**
   * Permanently delete user
   *
   * @param int $id
   *
   * @return void
   */
  public function delete_user( $id ) {

    if ( $this->action !== 'delete' ) {
      return;
    }

    if ( get_current_user_id() === $id ) {

      set_transient( '_xe_plugin_alert', 'own_account', 30 );

      wp_safe_redirect( _xe_plugin()->endpoints()->get_current_url() );
      exit;

    }

    if ( is_multisite() ) {

      require_once ABSPATH . 'wp-admin/includes/ms.php';
      wpmu_delete_user( $id );

    } else {

      require_once ABSPATH . 'wp-admin/includes/user.php';
      wp_delete_user( $id );

    }

    set_transient( '_xe_plugin_alert', 'deleted', 30 );

    wp_safe_redirect( _xe_plugin()->endpoints()->get_current_url() );
    exit;

  }

  /**
   * Handle endpoint actions.
   *
   * @return void
   */
  public function actions() {

    if ( ! $this->id ) {
      return;
    }

    switch ( $this->action ) {

      case 'trash':
        $this->trash( $this->id );
        break;

      case 'restore':
        $this->restore( $this->id );
        break;

      case 'delete':
        $this->delete( $this->id );
        break;

    }

  }

  /**
   * Search JOIN for unique posts.
   *
   * @param string   $join
   * @param \WP_Query $query
   *
   * @return string
   */
  public function search_join( $join, $query ) {

    global $wpdb;

    if ( ! $query->get( '_xe_plugin_search' ) ) {
      return $join;
    }

    return $join . " LEFT JOIN {$wpdb->postmeta} pm_search ON {$wpdb->posts}.ID = pm_search.post_id ";

  }

  /**
   * Search WHERE for unique posts.
   *
   * @param string   $where
   * @param \WP_Query $query
   *
   * @return string
   */
  public function search_where( $where, $query ) {

    global $wpdb;

    $search = $query->get( '_xe_plugin_search' );

    if ( ! $search ) {
      return $where;
    }

    $like = '%' . $wpdb->esc_like( $search ) . '%';

    // Find matching users.
    $user_ids = get_users( [
      'search'         => '*' . $search . '*',
      'search_columns' => [ 'display_name', 'user_login', 'user_email' ],
      'fields'         => 'ID',
    ] );

    $sql = $wpdb->prepare(
      "
      AND (
        {$wpdb->posts}.post_title LIKE %s
        OR {$wpdb->posts}.post_content LIKE %s
        OR pm_search.meta_value LIKE %s
      ",
      $like,
      $like,
      $like
    );

    // Search user IDs stored in meta if configured.
    if ( ! empty( $user_ids ) ) {

      $user_ids       = array_map( 'absint', $user_ids );
      $user_meta_keys = apply_filters( '_xe_plugin_search_user_meta_keys', [ '_assigned_to', '_user_id' ], $this );

      if ( ! empty( $user_meta_keys ) ) {

        $meta_keys_in = implode( "','", array_map( 'esc_sql', $user_meta_keys ) );
        $user_ids_in  = implode( ',', $user_ids );

        $sql .= "
          OR (
            pm_search.meta_key IN ('{$meta_keys_in}')
            AND pm_search.meta_value IN ({$user_ids_in})
          )
        ";

      }

    }

    // Search numerical ID if search query is numeric.
    if ( is_numeric( $search ) ) {

      $sql .= $wpdb->prepare(
        "
        OR {$wpdb->posts}.ID = %d
        ",
        absint( $search )
      );

    }

    $sql .= ')';

    $where .= $sql;

    return $where;

  }

  /**
   * Search GROUP BY for unique posts.
   *
   * @param string    $groupby
   * @param \WP_Query $query
   *
   * @return string
   */
  public function search_groupby( $groupby, $query ) {

    global $wpdb;

    if ( ! $query->get( '_xe_plugin_search' ) ) {
      return $groupby;
    }

    return "{$wpdb->posts}.ID";

  }

}
