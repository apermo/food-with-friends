<?php

declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages are sent as JSON and displayed as text nodes.

namespace Apermo\FoodWithFriends;

use Closure;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Provides the REST API of the event page.
 *
 * Every successful request returns the current state of the event, so the page always shows the latest responses.
 */
final class RestController {

	public const REST_NAMESPACE = 'food-with-friends/v1';

	private const EVENT_ROUTE = '/events/(?P<event_id>\d+)';
	private const ITEM_ROUTE  = '/items/(?P<item_id>\d+)';

	/**
	 * Uses the given storage.
	 *
	 * @param ItemRepository $items Item storage.
	 */
	public function __construct( private readonly ItemRepository $items ) {
	}

	/**
	 * Adds the hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action(
			'rest_api_init',
			static fn () => ( new self( new ItemRepository() ) )->register_routes(),
		);
	}

	/**
	 * Registers the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$flag = [ 'type' => 'boolean' ];

		$this->route( self::EVENT_ROUTE . '/items', WP_REST_Server::READABLE, $this->list_items( ... ), $this->can_view( ... ) );
		$this->route(
			self::EVENT_ROUTE . '/items',
			WP_REST_Server::CREATABLE,
			$this->create_item( ... ),
			$this->can_participate( ... ),
			[
				'want' => $flag,
				'want_plus_one' => $flag,
				'bring' => $flag,
			],
		);
		$this->route( self::EVENT_ROUTE . '/plus-one', 'PUT', $this->set_plus_one( ... ), $this->can_participate( ... ) );
		$this->route( self::EVENT_ROUTE . '/plus-one', 'DELETE', $this->remove_plus_one( ... ), $this->can_participate( ... ) );
		$this->route( self::EVENT_ROUTE . '/closed', 'PUT', $this->set_closed( ... ), $this->can_organize( ... ), [ 'closed' => $flag + [ 'required' => true ] ] );
		$this->route( self::EVENT_ROUTE . '/import', 'POST', $this->import( ... ), $this->can_organize( ... ), [ 'include_duplicates' => $flag ] );
		$this->route( self::EVENT_ROUTE . '/import/preview', 'POST', $this->preview_import( ... ), $this->can_organize( ... ) );
		$this->route( self::ITEM_ROUTE, 'PUT', $this->update_item( ... ), $this->can_edit_item( ... ) );
		$this->route( self::ITEM_ROUTE, 'DELETE', $this->delete_item( ... ), $this->can_edit_item( ... ) );
		$this->route( self::ITEM_ROUTE . '/want', 'PUT', $this->set_want( ... ), $this->can_respond( ... ), [ 'plus_one' => $flag ] );
		$this->route( self::ITEM_ROUTE . '/want', 'DELETE', $this->remove_want( ... ), $this->can_respond( ... ), [ 'plus_one' => $flag ] );
		$this->route( self::ITEM_ROUTE . '/bring', 'PUT', $this->set_bring( ... ), $this->can_respond( ... ) );
		$this->route( self::ITEM_ROUTE . '/bring', 'DELETE', $this->remove_bring( ... ), $this->can_respond( ... ) );
	}

	/**
	 * Checks whether the current user may see the event.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return bool|WP_Error
	 */
	public function can_view( WP_REST_Request $request ): bool|WP_Error {
		$event = Event::find( $this->url_id( $request, 'event_id' ) );

		return $event === null ? $this->not_found() : Access::can_view( $event, get_current_user_id() );
	}

	/**
	 * Checks whether the current user may add items to the event.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return bool|WP_Error
	 */
	public function can_participate( WP_REST_Request $request ): bool|WP_Error {
		$event = Event::find( $this->url_id( $request, 'event_id' ) );

		return $this->check_participation( $event );
	}

	/**
	 * Checks whether the current user may respond to the item.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return bool|WP_Error
	 */
	public function can_respond( WP_REST_Request $request ): bool|WP_Error {
		$item  = $this->items->find( $this->url_id( $request, 'item_id' ) );
		$event = Event::find( $item->event_id ?? 0 );

		return $this->check_participation( $event );
	}

	/**
	 * Checks whether the current user may edit or delete the item.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return bool|WP_Error
	 */
	public function can_edit_item( WP_REST_Request $request ): bool|WP_Error {
		$item  = $this->items->find( $this->url_id( $request, 'item_id' ) );
		$event = Event::find( $item->event_id ?? 0 );

		if ( $item === null || $event === null ) {
			return $this->not_found();
		}

		$participation = $this->check_participation( $event );

		return $participation === true ? Access::can_edit_item( $event, $item, get_current_user_id() ) : $participation;
	}

	/**
	 * Checks whether the current user organizes the event.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return bool|WP_Error
	 */
	public function can_organize( WP_REST_Request $request ): bool|WP_Error {
		$event = Event::find( $this->url_id( $request, 'event_id' ) );
		if ( $event === null ) {
			return $this->not_found();
		}

		return Access::can_view( $event, get_current_user_id() ) && Access::is_organizer( $event, get_current_user_id() );
	}

	/**
	 * Returns the items of an event.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function list_items( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->state( $this->url_id( $request, 'event_id' ) );
	}

	/**
	 * Adds an item, optionally with the responses of the current user.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response|WP_Error
	 *
	 * @throws InvalidInput If the input is not usable.
	 */
	public function create_item( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$event_id = $this->url_id( $request, 'event_id' );
		$user_id  = get_current_user_id();
		$data     = ItemData::from_input( $request->get_params() );
		if ( $request['want_plus_one'] === true ) {
			$this->require_plus_one( $event_id );
		}

		$item_id = $this->items->create( $event_id, $data, $user_id );
		if ( $item_id === 0 ) {
			return $this->not_saved();
		}

		if ( $request['want'] === true ) {
			$this->items->set_want( $item_id, $user_id );
		}
		if ( $request['want_plus_one'] === true ) {
			$this->items->set_plus_one_want( $item_id, $user_id );
		}
		if ( $request['bring'] === true ) {
			$this->items->set_bring( $item_id, $user_id, null );
		}

		return $this->state( $event_id, 201 );
	}

	/**
	 * Saves the plus one of the current user, or changes their name.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response|WP_Error
	 *
	 * @throws InvalidInput If the name is not usable.
	 */
	public function set_plus_one( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$event_id = $this->url_id( $request, 'event_id' );
		$name     = ItemData::parse_text( $request['name'], __( 'Name', 'food-with-friends' ) );
		$event    = Event::find( $event_id );
		$user_id  = get_current_user_id();

		// A request sent while the previous plus one was removed must not become one of the new person.
		if ( $event !== null && ! isset( $event->plus_ones()[ $user_id ] ) ) {
			$this->items->remove_plus_one_wants( $event_id, $user_id );
		}
		$event?->set_plus_one( $user_id, $name );

		return $this->state( $event_id );
	}

	/**
	 * Removes the plus one of the current user together with their requests.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function remove_plus_one( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$event_id = $this->url_id( $request, 'event_id' );
		$user_id  = get_current_user_id();

		Event::find( $event_id )?->remove_plus_one( $user_id );
		$this->items->remove_plus_one_wants( $event_id, $user_id );

		return $this->state( $event_id );
	}

	/**
	 * Closes or reopens requests and pledges.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function set_closed( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		Event::find( $this->url_id( $request, 'event_id' ) )?->set_closed( $request['closed'] );

		return $this->state( $this->url_id( $request, 'event_id' ) );
	}

	/**
	 * Returns what an import would add, without saving anything.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response
	 *
	 * @throws InvalidInput If the list is not usable.
	 */
	public function preview_import( WP_REST_Request $request ): WP_REST_Response {
		[ $items, $duplicates ] = $this->read_import( $request );

		return new WP_REST_Response(
			[
				'items' => \array_map(
					static fn ( ItemData $item, bool $duplicate ): array => [
						...\get_object_vars( $item ),
						'duplicate' => $duplicate,
					],
					$items,
					$duplicates,
				),
			],
		);
	}

	/**
	 * Adds the items of a list, skips existing ones unless requested otherwise.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response|WP_Error
	 *
	 * @throws InvalidInput If the list is not usable.
	 */
	public function import( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$event_id               = $this->url_id( $request, 'event_id' );
		[ $items, $duplicates ] = $this->read_import( $request );

		$created = [];
		foreach ( $items as $index => $item ) {
			if ( $duplicates[ $index ] && $request['include_duplicates'] !== true ) {
				continue;
			}

			$item_id = $this->items->create( $event_id, $item, get_current_user_id() );
			if ( $item_id === 0 ) {
				\array_map( [ $this->items, 'delete' ], $created );

				return $this->not_saved();
			}
			$created[] = $item_id;
		}

		return $this->state( $event_id, 201 );
	}

	/**
	 * Replaces the fields of an item.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response|WP_Error
	 *
	 * @throws InvalidInput If the input is not usable.
	 */
	public function update_item( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$item_id = $this->url_id( $request, 'item_id' );
		$data    = ItemData::from_input( $request->get_params() );
		$item    = $this->items->find( $item_id );

		// The pledged amounts would silently get a different meaning, 200 g would become 200 kg.
		if ( $item !== null && $item->data->unit !== $data->unit && \array_sum( $item->brings ) > 0 ) {
			throw new InvalidInput(
				__( 'The unit cannot be changed, guests have already pledged amounts in it.', 'food-with-friends' ),
			);
		}

		if ( ! $this->items->update( $item_id, $data ) ) {
			return $this->not_saved();
		}

		return $this->state_of_item( $request );
	}

	/**
	 * Deletes an item.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_item( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$item_id  = $this->url_id( $request, 'item_id' );
		$event_id = $this->items->find( $item_id )->event_id ?? 0;
		$this->items->delete( $item_id );

		return $this->state( $event_id );
	}

	/**
	 * Saves that the current user or their plus one wants the item.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response|WP_Error
	 *
	 * @throws InvalidInput If the user has no plus one.
	 */
	public function set_want( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$item_id = $this->url_id( $request, 'item_id' );
		if ( $request['plus_one'] === true ) {
			$this->require_plus_one( $this->items->find( $item_id )->event_id ?? 0 );
			$this->items->set_plus_one_want( $item_id, get_current_user_id() );
		} else {
			$this->items->set_want( $item_id, get_current_user_id() );
		}

		return $this->state_of_item( $request );
	}

	/**
	 * Removes that the current user or their plus one wants the item.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function remove_want( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$item_id = $this->url_id( $request, 'item_id' );
		if ( $request['plus_one'] === true ) {
			$this->items->remove_plus_one_want( $item_id, get_current_user_id() );
		} else {
			$this->items->remove_want( $item_id, get_current_user_id() );
		}

		return $this->state_of_item( $request );
	}

	/**
	 * Saves that the current user brings the item.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response|WP_Error
	 *
	 * @throws InvalidInput If the amount is not usable.
	 */
	public function set_bring( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$amount = ItemData::parse_amount( $request['amount'] );
		$this->items->set_bring( $this->url_id( $request, 'item_id' ), get_current_user_id(), $amount );

		return $this->state_of_item( $request );
	}

	/**
	 * Removes that the current user brings the item.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function remove_bring( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$this->items->remove_bring( $this->url_id( $request, 'item_id' ), get_current_user_id() );

		return $this->state_of_item( $request );
	}

	/**
	 * Checks that the current user has a plus one in the event.
	 *
	 * @param int $event_id Event ID.
	 *
	 * @return void
	 *
	 * @throws InvalidInput If there is none.
	 */
	private function require_plus_one( int $event_id ): void {
		if ( ! isset( Event::find( $event_id )?->plus_ones()[ get_current_user_id() ] ) ) {
			throw new InvalidInput( __( 'Please add your plus one first.', 'food-with-friends' ), InvalidInput::OUTDATED );
		}
	}

	/**
	 * Reads an ID from the URL. Parameters of the same name in the body would otherwise take precedence.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param string          $name    Name of the ID.
	 *
	 * @return int
	 */
	private function url_id( WP_REST_Request $request, string $name ): int {
		return (int) ( $request->get_url_params()[ $name ] ?? 0 );
	}

	/**
	 * Reads the submitted list and compares it with the items of the event.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return array{array<int, ItemData>, array<int, bool>} Items and whether each one is a duplicate.
	 *
	 * @throws InvalidInput If the list is not usable.
	 */
	private function read_import( WP_REST_Request $request ): array {
		$json     = $request['json'];
		$items    = ItemImport::parse( \is_string( $json ) ? $json : '' );
		$existing = \array_map(
			static fn ( Item $item ): string => $item->data->name,
			$this->items->all( $this->url_id( $request, 'event_id' ) ),
		);

		return [ $items, ItemImport::find_duplicates( $items, $existing ) ];
	}

	/**
	 * Checks whether the current user may take part in the event and explains a closed event.
	 *
	 * @param Event|null $event Event.
	 *
	 * @return bool|WP_Error
	 */
	private function check_participation( ?Event $event ): bool|WP_Error {
		if ( $event === null ) {
			return $this->not_found();
		}

		$user_id = get_current_user_id();
		if ( Access::can_participate( $event, $user_id ) ) {
			return true;
		}

		if ( $user_id > 0 && Access::can_view( $event, $user_id ) ) {
			return new WP_Error(
				'food_friends_closed',
				__( 'Requests and pledges are closed.', 'food-with-friends' ),
				[ 'status' => 403 ],
			);
		}

		return false;
	}

	/**
	 * Registers a route and reports invalid input as client error.
	 *
	 * @param string                              $path       Route below the namespace.
	 * @param string                              $methods    HTTP methods.
	 * @param Closure                             $callback   Handles the request.
	 * @param Closure                             $permission Checks the access.
	 * @param array<string, array<string, mixed>> $args Parameters that WordPress validates.
	 *
	 * @return void
	 */
	private function route( string $path, string $methods, Closure $callback, Closure $permission, array $args = [] ): void {
		register_rest_route(
			self::REST_NAMESPACE,
			$path,
			[
				'args'                => $args,
				'methods'             => $methods,
				'permission_callback' => $permission,
				'callback'            => function ( WP_REST_Request $request ) use ( $callback ): WP_REST_Response|WP_Error {
					try {
						return $callback( $request );
					} catch ( InvalidInput $exception ) {
						return $this->invalid_input( $exception );
					}
				},
			],
		);
	}

	/**
	 * Returns the state of the event the requested item belongs to.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	private function state_of_item( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->state( $this->items->find( $this->url_id( $request, 'item_id' ) )->event_id ?? 0 );
	}

	/**
	 * Returns the current state of an event for the current user.
	 *
	 * @param int $event_id Event ID.
	 * @param int $status   HTTP status.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	private function state( int $event_id, int $status = 200 ): WP_REST_Response|WP_Error {
		$event = Event::find( $event_id );
		if ( $event === null ) {
			return $this->not_found();
		}

		$state = EventState::for_user( $event, $this->items->all( $event_id ), get_current_user_id() );

		return new WP_REST_Response( $state, $status );
	}

	/**
	 * Builds the error for unknown events and items.
	 *
	 * @return WP_Error
	 */
	private function not_found(): WP_Error {
		return new WP_Error(
			'food_friends_not_found',
			__( 'This event or item does not exist anymore.', 'food-with-friends' ),
			[ 'status' => 404 ],
		);
	}

	/**
	 * Builds the error for input the user has to correct.
	 *
	 * @param InvalidInput $exception Reason.
	 *
	 * @return WP_Error
	 */
	private function invalid_input( InvalidInput $exception ): WP_Error {
		$status = $exception->getCode() === InvalidInput::OUTDATED ? InvalidInput::OUTDATED : 400;

		return new WP_Error( 'food_friends_invalid_input', $exception->getMessage(), [ 'status' => $status ] );
	}

	/**
	 * Builds the error for items the database did not accept.
	 *
	 * @return WP_Error
	 */
	private function not_saved(): WP_Error {
		return new WP_Error(
			'food_friends_not_saved',
			__( 'The item could not be saved.', 'food-with-friends' ),
			[ 'status' => 500 ],
		);
	}
}
