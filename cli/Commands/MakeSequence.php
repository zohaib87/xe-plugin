<?php
/**
 * Make sequence command
 *
 * @package Xe Plugin
 */

namespace XePlugin\CLI\Commands;

class MakeSequence {

  /**
   * Handle command
   *
   * @param array $argv Command arguments.
   *
   * @return void
   */
  public function handle( array $argv ): void {

    $name = $argv[2] ?? null;

    if ( empty( $name ) ) {

      echo "Sequence name required.\n";

      return;

    }

    $class = str_replace(
      ' ',
      '',
      ucwords(
        str_replace(
          [ '-', '_' ],
          ' ',
          $name
        )
      )
    );

    $table_name = strtolower( $name );

    $label = ucwords( str_replace( '_', ' ', $table_name ) );

    $stub = file_get_contents(
      dirname( __DIR__, 2 ) . '/stubs/MakeSequence.stub'
    );

    $stub = str_replace(
      [
        '{{label}}',
        '{{class}}',
        '{{table_name}}',
      ],
      [
        $label,
        $class,
        $table_name,
      ],
      $stub
    );

    $dir = dirname( __DIR__, 2 ) . '/src/Database/Sequences';

    if ( ! is_dir( $dir ) ) {
      mkdir( $dir, 0755, true );
    }

    $path = $dir . '/' . $class . '.php';

    if ( file_exists( $path ) ) {

      echo "Sequence already exists.\n";

      return;

    }

    file_put_contents( $path, $stub );

    exec( 'composer dump-autoload' );

    echo "Sequence created successfully.\n";

  }

}
