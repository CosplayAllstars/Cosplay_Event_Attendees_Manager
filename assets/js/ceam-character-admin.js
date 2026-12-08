jQuery(function ($) {
	'use strict';

	var frame;

	$('#ceam-select-character-image').on('click', function (event) {
		event.preventDefault();

		if (frame) {
			frame.open();
			return;
		}

		frame = wp.media({
			title: ceamCharacterMedia.title,
			button: { text: ceamCharacterMedia.button },
			library: { type: 'image' },
			multiple: false
		});

		frame.on('select', function () {
			var attachment = frame.state().get('selection').first().toJSON();
			var imageUrl = attachment.sizes && attachment.sizes.thumbnail
				? attachment.sizes.thumbnail.url
				: attachment.url;

			$('#ceam-character-image-id').val(attachment.id);
			$('#ceam-character-image-preview').html(
				$('<img>', {
					src: imageUrl,
					alt: '',
					css: { maxWidth: '150px', height: 'auto', display: 'block', marginBottom: '8px' }
				})
			);
			$('#ceam-remove-character-image').prop('disabled', false);
		});

		frame.open();
	});

	$('#ceam-remove-character-image').on('click', function (event) {
		event.preventDefault();
		$('#ceam-character-image-id').val('0');
		$('#ceam-character-image-preview').empty();
		$(this).prop('disabled', true);
	});

	function updateAllocationLimit() {
		var isCapped = 'capped' === $('#ceam-allocation-type').val();
		$('#ceam-allocation-limit').prop('disabled', !isCapped);
	}

	$('#ceam-allocation-type').on('change', updateAllocationLimit);
	updateAllocationLimit();

	// 0.24.0: two-step in-page confirmation for the Archive and
	// Delete links, replacing the old window.confirm() on Delete
	// (and giving Archive the confirmation it never had). The
	// first click arms the link and re-labels it with its
	// data-ceam-confirm-label; the second click follows it to the
	// same nonce-protected handler. This is the plugin's standard
	// pattern (see the proposals screen). Without this script the
	// links simply work on the first click.
	$(document).on('click', '.ceam-confirm-link', function (event) {
		var link = $(this);
		if ('1' === link.attr('data-ceam-armed')) {
			return;
		}
		event.preventDefault();
		link.attr('data-ceam-armed', '1');
		link.text(link.attr('data-ceam-confirm-label') || 'Confirm?');
	});
});
