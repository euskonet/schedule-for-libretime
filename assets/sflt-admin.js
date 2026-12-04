/* Schedule for LibreTime — settings screen. */
( function ( $ ) {
	'use strict';

	$( function () {
		$( '.sflt-color' ).wpColorPicker();

		// Unticked = hidden: keep one hidden input per hidden show in sync with the checkboxes.
		var list = document.querySelector( '.sflt-shows' );
		if ( ! list ) {
			return;
		}
		var fieldName = list.getAttribute( 'data-field-name' );
		list.addEventListener( 'change', function ( event ) {
			var box = event.target;
			if ( ! box.classList || ! box.classList.contains( 'sflt-show-toggle' ) ) {
				return;
			}
			var li = box.closest( 'li' );
			var input = li.querySelector( 'input[type=hidden]' );
			if ( box.checked && input ) {
				input.remove();
			} else if ( ! box.checked && ! input ) {
				input = document.createElement( 'input' );
				input.type = 'hidden';
				input.name = fieldName;
				input.value = box.value;
				li.appendChild( input );
			}
		} );
	} );
}( jQuery ) );
