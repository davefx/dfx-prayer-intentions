/**
 * Panel helpers: Copy buttons, extra key-date rows, the search of the
 * intention another stands in for, and confirmations.
 */
( function () {
	'use strict';

	const strings = window.dfxprayAdmin || { copied: 'Copied!', copy: 'Copy', confirmDelete: 'Continue?' };

	function copyText( textarea ) {
		if ( navigator.clipboard && window.isSecureContext ) {
			return navigator.clipboard.writeText( textarea.value );
		}

		textarea.focus();
		textarea.select();
		document.execCommand( 'copy' );
		return Promise.resolve();
	}

	document.addEventListener( 'click', function ( event ) {
		const copy = event.target.closest( '[data-dfxpray-copy]' );
		if ( copy ) {
			const textarea = document.getElementById( copy.dataset.dfxprayCopy );
			if ( textarea ) {
				copyText( textarea ).then( function () {
					copy.textContent = strings.copied;
					copy.dataset.copied = '1';
					window.setTimeout( function () {
						copy.textContent = strings.copy;
						delete copy.dataset.copied;
					}, 2000 );
				} );
			}
			return;
		}

		const link = event.target.closest( '[data-dfxpray-copy-text]' );
		if ( link ) {
			const done = function () {
				link.textContent = strings.copied;
				window.setTimeout( function () {
					link.textContent = strings.copyLink || strings.copy;
				}, 2000 );
			};
			if ( navigator.clipboard && window.isSecureContext ) {
				navigator.clipboard.writeText( link.dataset.dfxprayCopyText ).then( done );
			} else {
				const field = document.createElement( 'textarea' );
				field.value = link.dataset.dfxprayCopyText;
				document.body.appendChild( field );
				field.select();
				document.execCommand( 'copy' );
				field.remove();
				done();
			}
			return;
		}

		const add = event.target.closest( '[data-dfxpray-add-row]' );
		if ( add ) {
			const rows = add.parentElement.querySelector( '[data-dfxpray-rows]' );
			const last = rows && rows.querySelector( '[data-dfxpray-row]:last-child' );
			if ( last ) {
				const clone = last.cloneNode( true );
				clone.querySelectorAll( 'input' ).forEach( function ( input ) {
					input.value = '';
				} );
				rows.appendChild( clone );
			}
		}
	} );

	/*
	 * The intention form: only the fields that apply to its kind, the
	 * beneficiary only when it is someone else, "How we call them" when the
	 * name has more than one word, and no review date when it ends on a day.
	 */
	function syncIntention( form ) {
		const field = function ( name ) {
			return form.querySelector( '[name="intention[' + name + ']"]' );
		};
		const show = function ( node, visible ) {
			node.hidden = ! visible;
			node.querySelectorAll( 'input, select, textarea' ).forEach( function ( control ) {
				control.disabled = ! visible;
			} );
		};
		const words = function ( text ) {
			return String( text || '' ).trim().split( /\s+/ ).filter( Boolean );
		};

		const kind = field( 'type' ) ? field( 'type' ).value : '';
		form.querySelectorAll( '[data-dfxpray-kinds]' ).forEach( function ( node ) {
			show( node, node.dataset.dfxprayKinds.split( ' ' ).indexOf( kind ) !== -1 );
		} );
		const dateLabel = form.querySelector( '[data-dfxpray-date-label]' );
		if ( dateLabel ) {
			dateLabel.textContent = 'deceased' === kind ? dateLabel.dataset.death : dateLabel.dataset.date;
		}

		const forThemselves = field( 'beneficiary_is_requester' );
		form.querySelectorAll( '[data-dfxpray-beneficiary]' ).forEach( function ( node ) {
			show( node, ! ( forThemselves && forThemselves.checked ) );
		} );

		form.querySelectorAll( '[data-dfxpray-called]' ).forEach( function ( node ) {
			const person = node.dataset.dfxprayCalled;
			const name = field( person + '_name' );
			const called = field( person + '_first_name' );
			if ( 'beneficiary' === person && forThemselves && forThemselves.checked ) {
				return;
			}
			show( node, words( name.value ).length > 1 || '' !== called.value.trim() );
			called.placeholder = words( name.value )[ 0 ] || '';
		} );

		const review = field( 'next_review' );
		const ends = field( 'ends_on' );
		if ( review && ends ) {
			review.disabled = '' !== ends.value;
		}
	}

	document.querySelectorAll( 'form.dfxpray-steps' ).forEach( function ( form ) {
		form.addEventListener( 'input', function () {
			syncIntention( form );
		} );
		form.addEventListener( 'change', function () {
			syncIntention( form );
		} );
		syncIntention( form );
	} );

	/*
	 * "Stands in for, while it lasts": the list of intentions becomes a
	 * search box. Every word typed must appear in the line, accents and case
	 * aside; with nothing typed, the same person comes first.
	 */
	const fold = function ( text ) {
		return String( text || '' ).normalize( 'NFD' ).replace( /[\u0300-\u036f]/g, '' ).toLowerCase();
	};

	document.querySelectorAll( '[data-dfxpray-replaces]' ).forEach( function ( cell, index ) {
		const select = cell.querySelector( 'select' );
		const options = Array.prototype.filter.call( select.options, function ( option ) {
			return '' !== option.value;
		} );
		const listId = 'dfxpray-replaces-list-' + index;
		let active = -1;
		let shown = [];

		const chosen = document.createElement( 'p' );
		chosen.className = 'dfxpray-replaces-chosen';
		const chosenText = document.createElement( 'span' );
		const remove = document.createElement( 'button' );
		remove.type = 'button';
		remove.className = 'button-link';
		remove.textContent = strings.remove || 'Remove';
		chosen.append( chosenText, ' ', remove );

		const search = document.createElement( 'input' );
		search.type = 'search';
		search.className = 'regular-text';
		search.id = select.id;
		search.placeholder = strings.searchIntention || '';
		search.autocomplete = 'off';
		search.setAttribute( 'role', 'combobox' );
		search.setAttribute( 'aria-autocomplete', 'list' );
		search.setAttribute( 'aria-expanded', 'false' );
		search.setAttribute( 'aria-controls', listId );
		select.id = select.id + '-select';
		select.hidden = true;

		const list = document.createElement( 'ul' );
		list.id = listId;
		list.className = 'dfxpray-replaces-results';
		list.setAttribute( 'role', 'listbox' );
		list.hidden = true;

		select.after( chosen, search, list );

		function showChosen() {
			const option = select.selectedOptions[ 0 ];
			chosen.hidden = ! option || '' === option.value;
			chosenText.textContent = chosen.hidden ? '' : option.textContent;
		}

		function close() {
			list.hidden = true;
			search.setAttribute( 'aria-expanded', 'false' );
			search.removeAttribute( 'aria-activedescendant' );
			active = -1;
		}

		function choose( option ) {
			select.value = option.value;
			select.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			search.value = '';
			close();
			showChosen();
		}

		function mark( position ) {
			active = position;
			list.querySelectorAll( '[role="option"]' ).forEach( function ( item, i ) {
				item.setAttribute( 'aria-selected', i === active ? 'true' : 'false' );
				if ( i === active ) {
					search.setAttribute( 'aria-activedescendant', item.id );
					item.scrollIntoView( { block: 'nearest' } );
				}
			} );
		}

		function render() {
			const words = fold( search.value ).split( /\s+/ ).filter( Boolean );
			shown = options.filter( function ( option ) {
				const text = fold( option.textContent );
				return words.every( function ( word ) {
					return text.indexOf( word ) !== -1;
				} );
			} ).slice( 0, 8 );

			list.textContent = '';
			if ( ! shown.length ) {
				const empty = document.createElement( 'li' );
				empty.className = 'dfxpray-replaces-empty';
				empty.textContent = strings.noMatch || '';
				list.appendChild( empty );
			}
			shown.forEach( function ( option, i ) {
				const item = document.createElement( 'li' );
				item.id = listId + '-' + i;
				item.setAttribute( 'role', 'option' );
				item.textContent = option.textContent;
				item.addEventListener( 'mousedown', function ( event ) {
					event.preventDefault();
					choose( option );
				} );
				list.appendChild( item );
			} );
			list.hidden = false;
			search.setAttribute( 'aria-expanded', 'true' );
			mark( -1 );
		}

		search.addEventListener( 'focus', render );
		search.addEventListener( 'click', render );
		search.addEventListener( 'input', render );
		search.addEventListener( 'blur', close );
		search.addEventListener( 'keydown', function ( event ) {
			if ( 'ArrowDown' === event.key || 'ArrowUp' === event.key ) {
				event.preventDefault();
				if ( list.hidden ) {
					render();
				}
				const step = 'ArrowDown' === event.key ? 1 : -1;
				mark( Math.max( 0, Math.min( shown.length - 1, active + step ) ) );
			} else if ( 'Enter' === event.key ) {
				// Never submit the form from the search box.
				event.preventDefault();
				if ( shown[ active ] ) {
					choose( shown[ active ] );
				}
			} else if ( 'Escape' === event.key ) {
				close();
			}
		} );
		remove.addEventListener( 'click', function () {
			select.value = '';
			select.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			showChosen();
			search.focus();
		} );

		showChosen();
	} );

	// Closing as answered with a thanksgiving: the line it will show in the
	// digests, refreshed while its summary is written.
	document.querySelectorAll( '.dfxpray-thanks-preview' ).forEach( function ( preview ) {
		const form = preview.closest( 'form' );
		const box = form.querySelector( '[name="thanksgiving"]' );
		const reason = form.querySelector( '[name="reason"]' );
		const summary = form.querySelector( '[name="thanksgiving_summary"]' );
		const code = preview.querySelector( 'code' );
		let timer = null;

		function sync() {
			preview.hidden = ! box.checked || 'answered' !== reason.value;
		}

		function refresh() {
			if ( ! strings.ajaxUrl ) {
				return;
			}
			const body = new URLSearchParams( {
				action: strings.ajaxAction,
				_nonce: strings.nonce,
				op: 'thanksgiving_preview',
				intention_id: preview.dataset.intention,
				summary: summary.value,
			} );
			window.fetch( strings.ajaxUrl, { method: 'POST', credentials: 'same-origin', body } )
				.then( function ( response ) {
					return response.json();
				} )
				.then( function ( result ) {
					if ( result.ok ) {
						code.textContent = result.data.line;
					}
				} )
				.catch( function () {} );
		}

		box.addEventListener( 'change', sync );
		reason.addEventListener( 'change', sync );
		summary.addEventListener( 'input', function () {
			window.clearTimeout( timer );
			timer = window.setTimeout( refresh, 300 );
		} );
		sync();
	} );

	document.addEventListener( 'submit', function ( event ) {
		if ( event.target.classList.contains( 'dfxpray-confirm' ) && ! window.confirm( strings.confirmDelete ) ) {
			event.preventDefault();
		}
	} );
} )();
