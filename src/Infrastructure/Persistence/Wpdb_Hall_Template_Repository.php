<?php
/**
 * Contains the Wpdb_Hall_Template_Repository class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Persistence;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Application\Hall\Hall_Template_Repository;
use SkautDance\Events\Domain\Hall\Hall_Layout;
use SkautDance\Events\Domain\Hall\Hall_Template;
use SkautDance\Events\Domain\Hall\Hall_Template_Id;
use SkautDance\Events\Domain\Shared\Domain_Exception;
use SkautDance\Events\Infrastructure\Database\Table_Names;
use wpdb;

/**
 * Stores the hall templates of the current site in `{$wpdb->prefix}sd_hall_templates`.
 */
final class Wpdb_Hall_Template_Repository implements Hall_Template_Repository {

	private const FORMAT = 'Y-m-d H:i:s';

	/**
	 * Constructs the repository.
	 *
	 * @param wpdb $wpdb The database connection; its prefix follows `switch_to_blog()`.
	 */
	public function __construct( private readonly wpdb $wpdb ) {}

	/**
	 * The template with an ID, or null.
	 *
	 * @param Hall_Template_Id $id The ID.
	 */
	public function find( Hall_Template_Id $id ): ?Hall_Template {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
		$row = $this->wpdb->get_row( $this->wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $this->table(), $id->value() ), ARRAY_A );

		return is_array( $row ) ? $this->hydrate( $row ) : null;
	}

	/**
	 * A page of templates by name.
	 *
	 * @param int $page     The page, starting at 1.
	 * @param int $per_page The page size.
	 *
	 * @return list<Hall_Template>
	 */
	public function list( int $page, int $per_page ): array {
		$per_page = max( 1, $per_page );
		$offset   = ( max( 1, $page ) - 1 ) * $per_page;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
		$rows      = $this->wpdb->get_results( $this->wpdb->prepare( 'SELECT * FROM %i ORDER BY name ASC, id ASC LIMIT %d OFFSET %d', $this->table(), $per_page, $offset ), ARRAY_A );
		$templates = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$templates[] = $this->hydrate( $row );
		}

		return $templates;
	}

	/**
	 * The number of templates.
	 */
	public function count(): int {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
		return (int) $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT COUNT(*) FROM %i', $this->table() ) );
	}

	/**
	 * Stores a new template.
	 *
	 * @param Hall_Template $template The template without an ID.
	 *
	 * @throws RuntimeException If the database rejects the row.
	 */
	public function insert( Hall_Template $template ): Hall_Template_Id {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table.
		$inserted = $this->wpdb->insert(
			$this->table(),
			array_merge(
				$this->columns( $template ),
				array(
					'version'    => $template->version,
					'created_at' => $this->utc( $template->created_at ),
				)
			)
		);

		if ( 1 !== $inserted ) {
			throw new RuntimeException( 'The hall template could not be stored.' );
		}

		return new Hall_Template_Id( (int) $this->wpdb->insert_id );
	}

	/**
	 * Stores a changed template and increments its version.
	 *
	 * @param Hall_Template $template The template with the version it was loaded with.
	 *
	 * @throws Concurrent_Modification If the stored version differs.
	 */
	public function update( Hall_Template $template ): void {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		$updated = $this->wpdb->update(
			$this->table(),
			array_merge( $this->columns( $template ), array( 'version' => $template->version + 1 ) ),
			array(
				'id'      => $this->id( $template ),
				'version' => $template->version,
			)
		);

		if ( 1 !== $updated ) {
			throw new Concurrent_Modification( 'The hall template was changed in the meantime.' );
		}
	}

	/**
	 * Deletes a template.
	 *
	 * @param Hall_Template $template The template with the version it was loaded with.
	 *
	 * @throws Concurrent_Modification If the stored version differs.
	 */
	public function delete( Hall_Template $template ): void {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		$deleted = $this->wpdb->delete(
			$this->table(),
			array(
				'id'      => $this->id( $template ),
				'version' => $template->version,
			),
			array( '%d', '%d' )
		);

		if ( 1 !== $deleted ) {
			throw new Concurrent_Modification( 'The hall template was changed in the meantime.' );
		}
	}

	/**
	 * The stored columns except the version and creation time.
	 *
	 * @param Hall_Template $template The template.
	 *
	 * @return array<string, string|int>
	 */
	private function columns( Hall_Template $template ): array {
		return array(
			'name'          => $template->name,
			'description'   => $template->description,
			'layout'        => $template->layout->to_json(),
			'layout_schema' => Hall_Layout::SCHEMA,
			'seat_count'    => $template->layout->seat_count(),
			'updated_at'    => $this->utc( $template->updated_at ),
		);
	}

	/**
	 * Builds a template from a row; the stored layout is validated again.
	 *
	 * @param array<array-key, mixed> $row The row.
	 *
	 * @throws RuntimeException If the stored data is invalid.
	 */
	private function hydrate( array $row ): Hall_Template {
		try {
			return new Hall_Template(
				new Hall_Template_Id( (int) $this->string( $row, 'id' ) ),
				$this->string( $row, 'name' ),
				$this->string( $row, 'description' ),
				Hall_Layout::from_json( $this->string( $row, 'layout' ) ),
				(int) $this->string( $row, 'version' ),
				$this->from_utc( $this->string( $row, 'created_at' ) ),
				$this->from_utc( $this->string( $row, 'updated_at' ) )
			);
		} catch ( Domain_Exception $exception ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output.
			throw new RuntimeException( 'Invalid hall template in the database.', 0, $exception );
		}
	}

	/**
	 * A column of a row as a string.
	 *
	 * @param array<array-key, mixed> $row    The row.
	 * @param string                  $column The column.
	 */
	private function string( array $row, string $column ): string {
		return is_scalar( $row[ $column ] ?? null ) ? (string) $row[ $column ] : '';
	}

	/**
	 * The ID of a stored template.
	 *
	 * @param Hall_Template $template The template.
	 *
	 * @throws RuntimeException If the template was never stored.
	 */
	private function id( Hall_Template $template ): int {
		if ( null === $template->id ) {
			throw new RuntimeException( 'The hall template has not been stored yet.' );
		}

		return $template->id->value();
	}

	/**
	 * A time as a UTC database value.
	 *
	 * @param DateTimeImmutable $time The time.
	 */
	private function utc( DateTimeImmutable $time ): string {
		return $time->setTimezone( new DateTimeZone( 'UTC' ) )->format( self::FORMAT );
	}

	/**
	 * A UTC database value as a time.
	 *
	 * @param string $value The value.
	 *
	 * @throws RuntimeException If the value is malformed.
	 */
	private function from_utc( string $value ): DateTimeImmutable {
		$time = DateTimeImmutable::createFromFormat( '!' . self::FORMAT, $value, new DateTimeZone( 'UTC' ) );

		if ( false === $time ) {
			throw new RuntimeException( 'Malformed time in the database.' );
		}

		return $time;
	}

	/**
	 * The hall templates table of the current site.
	 */
	private function table(): string {
		return ( new Table_Names( $this->wpdb->prefix ) )->get( 'hall_templates' );
	}
}
