/**
 * Renders the planner on the event page.
 *
 * The server returns the complete state after every change, so the page is always rendered as a whole. All texts are
 * inserted as text nodes, never as HTML.
 */
( function () {
	'use strict';

	const { __, _n, sprintf } = wp.i18n;
	const { root, nonce, eventId, loginUrl, state: initialState } = window.foodFriendsEvent;
	const app = document.getElementById( 'food-friends' );

	if ( ! app ) {
		return;
	}

	let state = initialState;
	let preview = null;
	let busy = false;

	const numberFormat = new Intl.NumberFormat( document.documentElement.lang || undefined, {
		maximumFractionDigits: 3,
		// "1.000" could be read as one, and guests would enter amounts the same way.
		useGrouping: false,
	} );

	/**
	 * Creates an element. Properties starting with "on" are event listeners, everything else is an attribute.
	 */
	function h( tag, props, ...children ) {
		const element = document.createElement( tag );
		Object.entries( props || {} ).forEach( ( [ name, value ] ) => {
			if ( name.startsWith( 'on' ) ) {
				element.addEventListener( name.slice( 2 ), value );
			} else if ( value !== false && value !== null && value !== undefined ) {
				element.setAttribute( name, value === true ? '' : value );
			}
		} );
		element.append( ...children.flat( Infinity ).filter( ( child ) => child !== null && child !== false ) );
		return element;
	}

	function button( label, props ) {
		return h( 'button', { type: 'button', class: 'food-friends-button wp-element-button', ...props }, label );
	}

	function hidden( text ) {
		return h( 'span', { class: 'food-friends-hidden' }, text );
	}

	function field( label, id, props, text = '' ) {
		return h(
			'p',
			{ class: 'food-friends-field' },
			h( 'label', { for: id }, label ),
			h( props.rows ? 'textarea' : 'input', { id, ...props }, text ),
		);
	}

	function checkbox( label, id, checked ) {
		return h( 'p', { class: 'food-friends-check' }, h( 'input', { type: 'checkbox', id, checked } ), h( 'label', { for: id }, label ) );
	}

	function value( id ) {
		return document.getElementById( id ).value;
	}

	function isChecked( id ) {
		return document.getElementById( id ).checked;
	}

	function formatAmount( amount, unit ) {
		const number = numberFormat.format( amount );
		return unit ? number + '\u00a0' + unit : number;
	}

	function withAmount( name, amount, unit ) {
		return amount === null ? name : formatAmount( amount, unit ) + ' ' + name;
	}

	/**
	 * Groups items by category in alphabetical order, items without a category come last.
	 */
	function byCategory( items ) {
		const groups = new Map();
		items.forEach( ( item ) => {
			const key = item.category.toLowerCase();
			if ( ! groups.has( key ) ) {
				groups.set( key, { title: item.category || __( 'Other', 'food-with-friends' ), items: [] } );
			}
			groups.get( key ).items.push( item );
		} );
		return [ ...groups.entries() ]
			.sort( ( [ a ], [ b ] ) => ( a === '' ) - ( b === '' ) || a.localeCompare( b ) )
			.map( ( [ , group ] ) => group );
	}

	const status = h( 'p', { class: 'food-friends-status', role: 'status' } );
	const alert = h( 'p', { class: 'food-friends-alert', role: 'alert' } );
	const content = h( 'div' );
	app.replaceChildren( content, h( 'div', { class: 'food-friends-messages' }, status, alert ) );

	async function request( method, path, body ) {
		const options = { credentials: 'same-origin', headers: { 'X-WP-Nonce': nonce } };
		if ( method !== 'GET' ) {
			// Some hosts block PUT and DELETE, WordPress reads the real method from the header.
			options.method = 'POST';
			options.headers[ 'X-HTTP-Method-Override' ] = method;
			options.headers[ 'Content-Type' ] = 'application/json';
			options.body = JSON.stringify( body || {} );
		}

		const response = await fetch( root + path, options );
		const data = await response.json();
		if ( ! response.ok ) {
			const error = new Error( data.message );
			error.code = data.code;
			error.status = response.status;
			throw error;
		}
		return data;
	}

	function errorMessage( error ) {
		if ( error.code === 'rest_cookie_invalid_nonce' || error.status === 401 ) {
			return __( 'Your session has expired. Please reload the page.', 'food-with-friends' );
		}
		return error.status ? error.message : __( 'No connection. Please try again.', 'food-with-friends' );
	}

	/**
	 * Runs a task while the planner is locked against further input, shows its result and restores the focus.
	 *
	 * The IDs are passed explicitly, because Safari does not focus buttons on click.
	 *
	 * @param {Function} task            Asynchronous task.
	 * @param {Object}   options         Options.
	 * @param {string}   options.trigger ID of the control that started the task, gets the focus after an error.
	 * @param {string}   options.focus   ID of the element to focus after success, defaults to the trigger.
	 * @param {string}   options.message Message after success.
	 * @param {string}   options.reset   ID of the container whose input is discarded after success.
	 */
	async function run( task, { trigger, focus = trigger, message = '', reset = '' } ) {
		if ( busy ) {
			return;
		}
		busy = true;
		app.setAttribute( 'aria-busy', 'true' );
		status.textContent = '';
		alert.textContent = '';

		const origin = document.activeElement;
		let target = focus;
		// Whoever continues typing elsewhere in the meantime stays there.
		const keepMovedFocus = () => {
			const active = document.activeElement;
			if ( active !== origin && active !== document.body && active.id ) {
				target = active.id;
			}
		};

		try {
			await task();
			keepMovedFocus();
			render( reset );
			status.textContent = message;
		} catch ( error ) {
			target = trigger;
			keepMovedFocus();
			// The page is outdated, e.g. because the event was closed or the item was deleted.
			if ( error.status === 403 || error.status === 404 ) {
				try {
					state = await request( 'GET', `/events/${ eventId }/items` );
				} catch {
					// The original error is shown below.
				}
			}
			render();
			alert.textContent = errorMessage( error );
		} finally {
			busy = false;
			app.removeAttribute( 'aria-busy' );
			( document.getElementById( target ) || document.getElementById( 'food-friends-title' ) ).focus();
		}
	}

	function change( method, path, body, options ) {
		return run( async () => {
			state = await request( method, path, body );
		}, options );
	}

	/**
	 * Renders everything and keeps unsaved input and opened sections, except in the container to reset.
	 */
	function render( reset = '' ) {
		const kept = [ ...content.querySelectorAll( 'input[id], textarea[id], details[id]' ) ].filter(
			( element ) => ! ( reset && element.closest( '#' + reset ) ),
		);

		content.replaceChildren( ...sections() );

		kept.forEach( ( old ) => {
			const element = document.getElementById( old.id );
			if ( ! element ) {
				return;
			}
			if ( old.tagName === 'DETAILS' ) {
				element.open = old.open;
			} else if ( old.type === 'checkbox' && old.checked !== old.defaultChecked ) {
				element.checked = old.checked;
			} else if ( old.type !== 'checkbox' && old.value !== old.defaultValue ) {
				element.value = old.value;
			}
		} );
	}

	function sections() {
		const { event, items } = state;

		return [
			closingSection( event ),
			event.can_participate && plusOneSection( event ),
			listSection( event, items ),
			event.can_participate && addSection( event, items ),
			items.length > 0 && shoppingSection( event, items ),
			event.is_organizer && importSection( event ),
		].filter( Boolean );
	}

	function closingSection( event ) {
		let text = __( 'Requests and pledges are closed.', 'food-with-friends' );
		if ( ! event.closed ) {
			text = event.closes_at
				? sprintf( /* translators: %s: date and time */ __( 'Requests and pledges are open until %s.', 'food-with-friends' ), event.closes_at )
				: __( 'Requests and pledges are open.', 'food-with-friends' );
		}

		const label = event.closed ? __( 'Reopen', 'food-with-friends' ) : __( 'Close now', 'food-with-friends' );
		const message = event.closed ? __( 'Requests and pledges are open again.', 'food-with-friends' ) : __( 'Requests and pledges are closed.', 'food-with-friends' );

		return h(
			'div',
			{ class: 'food-friends-closing' },
			h( 'p', {}, h( 'strong', {}, text ) ),
			event.is_organizer && button( label, {
				class: 'food-friends-toggle',
				id: 'food-friends-close',
				onclick: () => change( 'PUT', `/events/${ eventId }/closed`, { closed: ! event.closed }, { trigger: 'food-friends-close', message } ),
			} ),
			! event.can_participate && ! event.closed && h( 'p', {}, h( 'a', { href: loginUrl }, __( 'Log in to take part', 'food-with-friends' ) ) ),
		);
	}

	/**
	 * Renders the form for a second person without an account.
	 */
	function plusOneSection( event ) {
		const prefix = 'food-friends-plus-one';
		const path = `/events/${ eventId }/plus-one`;
		const plusOne = event.plus_one;
		let title = __( 'I am coming with a plus one', 'food-with-friends' );
		if ( plusOne ) {
			title = plusOne.name
				? sprintf( /* translators: %s: name of the plus one */ __( 'You are coming with %s', 'food-with-friends' ), plusOne.name )
				: __( 'You are coming with a plus one', 'food-with-friends' );
		}

		return h(
			'details',
			{ id: prefix },
			h(
				'summary',
				{ id: `${ prefix }-summary` },
				// One pan per person, the second one is only outlined until it belongs to someone. Decorative.
				h(
					'span',
					{ class: 'food-friends-pair', 'aria-hidden': 'true' },
					h( 'span', { class: 'food-friends-pan' } ),
					h( 'span', { class: plusOne ? 'food-friends-pan' : 'food-friends-pan is-free' } ),
				),
				h( 'span', {}, title ),
				// Screen readers already announce whether the section is open.
				h(
					'span',
					{ class: 'food-friends-hint', 'aria-hidden': 'true' },
					h( 'span', { class: 'food-friends-when-closed' }, plusOne ? __( 'Change', 'food-with-friends' ) : __( 'Add', 'food-with-friends' ) ),
					h( 'span', { class: 'food-friends-when-open' }, __( 'Close', 'food-with-friends' ) ),
				),
			),
			h(
				'form',
				{
					onsubmit: ( submitEvent ) => {
						submitEvent.preventDefault();
						change( 'PUT', path, { name: value( `${ prefix }-name` ) }, {
							message: __( 'Your plus one is saved.', 'food-with-friends' ),
							trigger: `${ prefix }-save`,
							focus: `${ prefix }-summary`,
							reset: prefix,
						} );
					},
				},
				field( __( 'Name (optional)', 'food-with-friends' ), `${ prefix }-name`, {
					type: 'text',
					maxlength: '100',
					autocomplete: 'off',
					value: plusOne ? plusOne.name : '',
				} ),
				h(
					'button',
					{ type: 'submit', class: 'food-friends-button wp-element-button', id: `${ prefix }-save` },
					plusOne ? __( 'Save name', 'food-with-friends' ) : __( 'Add plus one', 'food-with-friends' ),
				),
				plusOne
					? h(
						'button',
						{
							type: 'button',
							class: 'food-friends-quiet',
							id: `${ prefix }-remove`,
							onclick: () => {
								if ( window.confirm( __( 'Remove your plus one and everything they want?', 'food-with-friends' ) ) ) {
									change( 'DELETE', path, {}, {
										message: __( 'Your plus one and their requests are removed.', 'food-with-friends' ),
										trigger: `${ prefix }-remove`,
										focus: `${ prefix }-summary`,
										reset: prefix,
									} );
								}
							},
						},
						__( 'Remove plus one', 'food-with-friends' ),
					)
					: h( 'p', {}, __( 'You can then choose for each item whether you, your plus one or both of you want it.', 'food-with-friends' ) ),
			),
		);
	}

	/**
	 * Returns the label for requests of the own plus one.
	 */
	function plusOneWantLabel() {
		const { name } = state.event.plus_one;
		return name
			? sprintf( /* translators: %s: name of the plus one */ __( '%s wants this', 'food-with-friends' ), name )
			: __( 'My plus one wants this', 'food-with-friends' );
	}

	/**
	 * Lists everyone who wants an item, plus ones directly after the guest they come with.
	 */
	function wanters( item ) {
		const plusOneOf = ( user ) => item.plus_one_wants.find( ( host ) => host.id === user.id );
		const plusOneText = ( host ) => host.plus_one
			? sprintf( /* translators: 1: name of the plus one, 2: name of the guest they come with */ __( '%1$s (with %2$s)', 'food-with-friends' ), host.plus_one, host.name )
			: sprintf( /* translators: %s: name of a guest */ __( 'plus one of %s', 'food-with-friends' ), host.name );

		const names = item.wants.flatMap( ( user ) => {
			const host = plusOneOf( user );
			if ( ! host ) {
				return user.name;
			}
			return host.plus_one ? [ user.name, plusOneText( host ) ] : `${ user.name } +1`;
		} );
		const alone = item.plus_one_wants.filter( ( host ) => ! item.wants.some( ( user ) => user.id === host.id ) );
		return [ ...names, ...alone.map( plusOneText ) ];
	}

	function listSection( event, items ) {
		return h(
			'section',
			{ 'aria-labelledby': 'food-friends-title' },
			h( 'h2', { id: 'food-friends-title', tabindex: '-1' }, __( 'What we eat', 'food-with-friends' ) ),
			items.length === 0 && h( 'p', {}, __( 'Nothing planned yet.', 'food-with-friends' ) ),
			byCategory( items ).map( ( group ) => [
				h( 'h3', {}, group.title ),
				h( 'ul', { class: 'food-friends-items' }, group.items.map( ( item ) => itemView( event, item ) ) ),
			] ),
		);
	}

	function itemView( event, item ) {
		const id = `food-friends-item-${ item.id }`;
		const wantedBy = wanters( item );

		return h(
			'li',
			{ id },
			pan( item ),
			h( 'p', { class: 'food-friends-name' }, h( 'strong', {}, item.name ), ' ', h( 'span', { class: 'food-friends-need' }, needText( item ) ) ),
			( wantedBy.length > 0 || item.brings.length > 0 ) && h(
				'p',
				{ class: 'food-friends-people' },
				/* translators: %s: names */
				wantedBy.length > 0 && h( 'span', {}, sprintf( __( 'Wanted by: %s', 'food-with-friends' ), wantedBy.join( ', ' ) ) ),
				' ',
				/* translators: %s: names with amounts */
				item.brings.length > 0 && h( 'span', {}, sprintf( __( 'Brought by: %s', 'food-with-friends' ), bringers( item ) ) ),
			),
			( event.can_participate || item.can_edit ) && h(
				'div',
				{ class: 'food-friends-controls' },
				event.can_participate && responseControls( item, id ),
				item.can_edit && editForm( item, id ),
			),
		);
	}

	/**
	 * Renders a pan that is filled as far as the item is covered. Decorative, the need is also written as text.
	 */
	function pan( item ) {
		const element = h( 'span', { class: 'food-friends-pan', 'aria-hidden': 'true' } );
		const share = item.amount === null ? Number( item.covered ) : 1 - ( item.missing / item.amount );
		element.style.setProperty( '--food-friends-fill', `${ Math.round( share * 100 ) }%` );
		return element;
	}

	function myPledge( item ) {
		return item.brings.find( ( user ) => user.id === state.event.user_id );
	}

	/**
	 * Checks whether others already bring a part of the needed amount.
	 */
	function isPartlyPledged( item, userId ) {
		return item.amount !== null && item.brings.some( ( user ) => user.id !== userId && user.amount !== null );
	}

	/**
	 * Describes the pledged amount. A pledge without an amount stands for everything others do not bring.
	 */
	function pledgeText( item, user ) {
		if ( user.amount !== null ) {
			return formatAmount( user.amount, item.unit );
		}
		const text = isPartlyPledged( item, user.id ) ? __( 'the rest', 'food-with-friends' ) : __( 'all', 'food-with-friends' );
		// The amount next to each name would read as if everyone brought all of it.
		if ( item.brings.filter( ( other ) => other.amount === null ).length > 1 ) {
			return `${ text }, ${ __( 'shared', 'food-with-friends' ) }`;
		}
		return user.share ? `${ text }, ${ formatAmount( user.share, item.unit ) }` : text;
	}

	function bringers( item, users = item.brings ) {
		return users.map( ( user ) => `${ user.name } (${ pledgeText( item, user ) })` ).join( ', ' );
	}

	function needText( item ) {
		if ( item.covered ) {
			return item.amount === null
				? __( 'Covered', 'food-with-friends' )
				: sprintf( /* translators: %s: needed amount */ __( '%s, covered', 'food-with-friends' ), formatAmount( item.amount, item.unit ) );
		}
		if ( item.amount === null ) {
			return __( 'Nobody brings it yet', 'food-with-friends' );
		}
		/* translators: 1: missing amount, 2: needed amount */
		return sprintf( __( '%1$s of %2$s missing', 'food-with-friends' ), formatAmount( item.missing, item.unit ), formatAmount( item.amount, item.unit ) );
	}

	function wantToggle( item, id, label, pressed, body ) {
		return h(
			'button',
			{
				type: 'button',
				class: 'food-friends-toggle',
				id,
				'aria-pressed': String( pressed ),
				onclick: () => change( pressed ? 'DELETE' : 'PUT', `/items/${ item.id }/want`, body, {
					trigger: id,
					message: pressed ? __( 'Request removed.', 'food-with-friends' ) : __( 'Request saved.', 'food-with-friends' ),
				} ),
			},
			label,
			hidden( ': ' + item.name ),
		);
	}

	function responseControls( item, id ) {
		const mine = myPledge( item );
		const amountId = `${ id }-amount`;
		const amountName = item.unit
			? sprintf( /* translators: %s: unit */ __( 'Amount in %s', 'food-with-friends' ), item.unit )
			: __( 'Amount', 'food-with-friends' );
		const amountHint = isPartlyPledged( item, state.event.user_id )
			? __( '(empty for the rest)', 'food-with-friends' )
			: __( '(empty for all)', 'food-with-friends' );
		const context = hidden( ': ' + item.name );

		return [
			wantToggle( item, `${ id }-want`, __( 'I want this', 'food-with-friends' ), item.i_want, {} ),
			state.event.plus_one && wantToggle( item, `${ id }-want-plus-one`, plusOneWantLabel(), item.my_plus_one_wants, { plus_one: true } ),
			h(
				'form',
				{
					id: `${ id }-bring`,
					onsubmit: ( submitEvent ) => {
						submitEvent.preventDefault();
						change( 'PUT', `/items/${ item.id }/bring`, { amount: value( amountId ) }, {
							message: __( 'Pledge saved.', 'food-with-friends' ),
							trigger: `${ id }-bring-button`,
							reset: `${ id }-bring`,
						} );
					},
				},
				h(
					'span',
					{ class: 'food-friends-pledge' },
					h( 'label', { for: amountId, class: 'food-friends-hidden' }, `${ amountName } ${ amountHint }`, context.cloneNode( true ) ),
					h( 'input', {
						type: 'text',
						inputmode: 'decimal',
						id: amountId,
						placeholder: isPartlyPledged( item, state.event.user_id ) ? __( 'the rest', 'food-with-friends' ) : __( 'all', 'food-with-friends' ),
						value: mine && mine.amount !== null ? String( mine.amount ) : '',
					} ),
					item.unit && h( 'span', { class: 'food-friends-unit', 'aria-hidden': 'true' }, item.unit ),
					h(
						'button',
						{ type: 'submit', class: item.i_bring ? 'food-friends-toggle is-active' : 'food-friends-toggle', id: `${ id }-bring-button` },
						item.i_bring ? __( 'Update', 'food-with-friends' ) : __( 'I bring it', 'food-with-friends' ),
						context.cloneNode( true ),
					),
				),
				item.i_bring && h(
					'button',
					{
						type: 'button',
						class: 'food-friends-toggle',
						id: `${ id }-bring-remove`,
						onclick: () => change( 'DELETE', `/items/${ item.id }/bring`, {}, {
							message: __( 'Pledge removed.', 'food-with-friends' ),
							trigger: `${ id }-bring-remove`,
							focus: `${ id }-bring-button`,
							reset: `${ id }-bring`,
						} ),
					},
					__( 'I do not bring it', 'food-with-friends' ),
					context.cloneNode( true ),
				),
			),
		];
	}

	function itemFields( prefix, item ) {
		return h(
			'div',
			{ class: 'food-friends-fields' },
			field( __( 'What?', 'food-with-friends' ), `${ prefix }-name`, { type: 'text', required: true, maxlength: '100', autocomplete: 'off', value: item.name } ),
			field( __( 'Needed amount (optional)', 'food-with-friends' ), `${ prefix }-needed`, {
				type: 'text',
				inputmode: 'decimal',
				value: item.amount === null ? '' : String( item.amount ),
			} ),
			field( __( 'Unit (optional)', 'food-with-friends' ), `${ prefix }-unit`, { type: 'text', maxlength: '100', value: item.unit } ),
			field( __( 'Category (optional)', 'food-with-friends' ), `${ prefix }-category`, {
				type: 'text',
				maxlength: '100',
				list: 'food-friends-categories',
				value: item.category,
			} ),
		);
	}

	function itemInput( prefix ) {
		return {
			name: value( `${ prefix }-name` ),
			category: value( `${ prefix }-category` ),
			amount: value( `${ prefix }-needed` ),
			unit: value( `${ prefix }-unit` ),
		};
	}

	function editForm( item, id ) {
		return h(
			'details',
			{ id: `${ id }-edit` },
			h( 'summary', { id: `${ id }-summary` }, __( 'Edit', 'food-with-friends' ), hidden( ': ' + item.name ) ),
			h(
				'form',
				{
					onsubmit: ( submitEvent ) => {
						submitEvent.preventDefault();
						change( 'PUT', `/items/${ item.id }`, itemInput( id ), {
							message: __( 'Item saved.', 'food-with-friends' ),
							trigger: `${ id }-save`,
							focus: `${ id }-summary`,
							reset: `${ id }-edit`,
						} );
					},
				},
				itemFields( id, item ),
				h(
					'div',
					{ class: 'food-friends-actions' },
					h(
						'button',
						{ type: 'submit', class: 'food-friends-button wp-element-button', id: `${ id }-save` },
						__( 'Save', 'food-with-friends' ),
						hidden( ': ' + item.name ),
					),
					button( [ __( 'Delete', 'food-with-friends' ), hidden( ': ' + item.name ) ], {
						class: 'food-friends-toggle',
						id: `${ id }-delete`,
						onclick: () => {
							/* translators: %s: item name */
							if ( window.confirm( sprintf( __( 'Delete "%s" from the list?', 'food-with-friends' ), item.name ) ) ) {
								change( 'DELETE', `/items/${ item.id }`, {}, {
									message: __( 'Item deleted.', 'food-with-friends' ),
									trigger: `${ id }-delete`,
									focus: 'food-friends-title',
								} );
							}
						},
					} ),
				),
			),
		);
	}

	function addSection( event, items ) {
		const prefix = 'food-friends-add';
		const categories = [ ...new Set( items.map( ( item ) => item.category ).filter( Boolean ) ) ].sort();

		return h(
			'section',
			{ 'aria-labelledby': `${ prefix }-title` },
			h( 'h2', { id: `${ prefix }-title` }, __( 'Something missing?', 'food-with-friends' ) ),
			h( 'datalist', { id: 'food-friends-categories' }, categories.map( ( category ) => h( 'option', { value: category } ) ) ),
			h(
				'form',
				{
					id: prefix,
					onsubmit: ( submitEvent ) => {
						submitEvent.preventDefault();
						const input = itemInput( prefix );
						const body = {
							...input,
							want: isChecked( `${ prefix }-want` ),
							want_plus_one: Boolean( event.plus_one ) && isChecked( `${ prefix }-want-plus-one` ),
							bring: isChecked( `${ prefix }-bring` ),
						};
						change( 'POST', `/events/${ eventId }/items`, body, {
							/* translators: %s: item name */
							message: sprintf( __( '"%s" is on the list.', 'food-with-friends' ), input.name ),
							trigger: `${ prefix }-button`,
							focus: `${ prefix }-name`,
							reset: prefix,
						} );
					},
				},
				itemFields( prefix, { name: '', category: '', amount: null, unit: '' } ),
				h(
					'div',
					{ class: 'food-friends-actions' },
					checkbox( __( 'I want this', 'food-with-friends' ), `${ prefix }-want`, ! event.is_organizer ),
					event.plus_one && checkbox( plusOneWantLabel(), `${ prefix }-want-plus-one`, false ),
					checkbox( __( 'I bring this', 'food-with-friends' ), `${ prefix }-bring`, false ),
					h( 'button', { type: 'submit', class: 'food-friends-button wp-element-button', id: `${ prefix }-button` }, __( 'Add to the list', 'food-with-friends' ) ),
				),
			),
		);
	}

	/**
	 * Describes what the current user has to buy of an item.
	 *
	 * The organizer also buys what nobody brings.
	 */
	function shoppingLine( event, item ) {
		const mine = myPledge( item );
		const missing = event.is_organizer ? item.missing : 0;
		let amount = mine ? mine.share : null;
		if ( item.amount !== null ) {
			amount = missing + ( mine ? mine.share : 0 );
		}

		if ( amount === 0 ) {
			/* translators: %s: item name */
			return sprintf( __( '%s (others already bring everything)', 'food-with-friends' ), item.name );
		}

		const line = withAmount( item.name, amount, item.unit );
		const partners = mine && mine.amount === null ? item.brings.filter( ( user ) => user.amount === null && user.id !== mine.id ) : [];
		return partners.length === 0
			? line
			: sprintf( /* translators: 1: item with amount, 2: names */ __( '%1$s (together with %2$s)', 'food-with-friends' ), line, partners.map( ( user ) => user.name ).join( ', ' ) );
	}

	/**
	 * Renders the general shopping list for the organizer, and the list of their own pledges for everyone else.
	 */
	function shoppingSection( event, items ) {
		const isListed = ( item ) => {
			const mine = myPledge( item );
			return event.is_organizer ? ! item.covered || ( mine && mine.share !== 0 ) : mine;
		};
		const groups = byCategory( items.filter( isListed ) );
		if ( ! event.is_organizer && groups.length === 0 ) {
			return null;
		}

		const line = ( item ) => shoppingLine( event, item );
		const text = groups.map( ( group ) => [ group.title, ...group.items.map( ( item ) => '- ' + line( item ) ) ].join( '\n' ) ).join( '\n\n' );
		const others = ( item ) => item.brings.filter( ( user ) => user.id !== event.user_id );
		const pledged = event.is_organizer ? items.filter( ( item ) => others( item ).length > 0 ) : [];

		return h(
			'section',
			{ 'aria-labelledby': 'food-friends-shopping-title', class: 'food-friends-shopping' },
			h(
				'h2',
				{ id: 'food-friends-shopping-title' },
				event.is_organizer ? __( 'Shopping list', 'food-with-friends' ) : __( 'Your shopping list', 'food-with-friends' ),
			),
			! event.closed && h( 'p', {}, h( 'strong', {}, __( 'Not final yet: requests and pledges are still open.', 'food-with-friends' ) ) ),
			groups.length === 0 && h( 'p', {}, __( 'Nothing left to buy.', 'food-with-friends' ) ),
			h(
				'div',
				{ class: 'food-friends-columns' },
				groups.length > 0 && h(
					'div',
					{},
					groups.map( ( group ) => [
						h( 'h3', {}, group.title ),
						h( 'ul', {}, group.items.map( ( item ) => h( 'li', {}, line( item ) ) ) ),
					] ),
					button( __( 'Copy as text', 'food-with-friends' ), { class: 'food-friends-toggle', id: 'food-friends-copy-list', onclick: () => copy( text ) } ),
				),
				pledged.length > 0 && h(
					'div',
					{},
					h( 'h3', {}, __( 'Others bring', 'food-with-friends' ) ),
					h( 'ul', {}, pledged.map( ( item ) => h( 'li', {}, `${ item.name }: ${ bringers( item, others( item ) ) }` ) ) ),
				),
			),
		);
	}

	async function copy( text ) {
		status.textContent = '';
		alert.textContent = '';
		try {
			await navigator.clipboard.writeText( text );
			status.textContent = __( 'Copied.', 'food-with-friends' );
		} catch {
			alert.textContent = __( 'Copying is not possible here. Please select the text and copy it manually.', 'food-with-friends' );
		}
	}

	function importSection( event ) {
		const prefix = 'food-friends-import';

		return h(
			'details',
			{ id: prefix },
			h( 'summary', { id: `${ prefix }-summary` }, __( 'Import a list from an AI', 'food-with-friends' ) ),
			field( __( '1. Give this prompt to the AI of your choice', 'food-with-friends' ), `${ prefix }-prompt`, { rows: '8', readonly: true }, event.import_prompt ),
			button( __( 'Copy prompt', 'food-with-friends' ), { class: 'food-friends-toggle', id: `${ prefix }-copy`, onclick: () => copy( event.import_prompt ) } ),
			h(
				'form',
				{
					onsubmit: ( submitEvent ) => {
						submitEvent.preventDefault();
						const json = value( `${ prefix }-json` );
						run( async () => {
							preview = null;
							const { items } = await request( 'POST', `/events/${ eventId }/import/preview`, { json } );
							preview = { json, items };
						}, { trigger: `${ prefix }-check`, focus: `${ prefix }-preview-title` } );
					},
				},
				field( __( '2. Paste the answer here', 'food-with-friends' ), `${ prefix }-json`, { rows: '8', required: true, spellcheck: 'false' } ),
				h( 'button', { type: 'submit', class: 'food-friends-button wp-element-button', id: `${ prefix }-check` }, __( 'Check list', 'food-with-friends' ) ),
			),
			preview && previewView( prefix ),
		);
	}

	function previewView( prefix ) {
		const { json, items } = preview;
		const fresh = items.filter( ( item ) => ! item.duplicate ).length;

		return h(
			'div',
			{ id: `${ prefix }-preview` },
			h(
				'h3',
				{ id: `${ prefix }-preview-title`, tabindex: '-1' },
				/* translators: %d: number of items */
				sprintf( _n( '3. Import %d new item', '3. Import %d new items', fresh, 'food-with-friends' ), fresh ),
			),
			h( 'ul', {}, items.map( ( item ) => h(
				'li',
				{},
				withAmount( item.name, item.amount, item.unit ),
				item.category && ` (${ item.category })`,
				item.duplicate && h( 'em', {}, ' – ' + __( 'already on the list', 'food-with-friends' ) ),
			) ) ),
			fresh < items.length && checkbox( __( 'Import items that are already on the list again', 'food-with-friends' ), `${ prefix }-duplicates`, false ),
			button( __( 'Import', 'food-with-friends' ), {
				id: `${ prefix }-button`,
				onclick: () => {
					const duplicates = document.getElementById( `${ prefix }-duplicates` );
					run( async () => {
						state = await request( 'POST', `/events/${ eventId }/import`, {
							json,
							include_duplicates: Boolean( duplicates && duplicates.checked ),
						} );
						preview = null;
					}, { trigger: `${ prefix }-button`, message: __( 'The items are on the list.', 'food-with-friends' ), focus: 'food-friends-title', reset: prefix } );
				},
			} ),
		);
	}

	render();
} )();
