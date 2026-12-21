/*
 * MyBB Flair Plugin - the member chooser on the grant forms
 *
 * Turns <input data-flair-members="...xmlhttp.php?action=get_users"> into MyBB's own
 * member chooser, the select2 box the Send PM page uses for its recipients: type a few
 * letters, pick a member, and they join the list as a chip. The input's value stays what
 * the form posts without JavaScript - usernames separated by commas - so the server reads
 * both the same way.
 *
 * Loaded after select2 itself, on the Admin CP's grant page and the front end's.
 */
(function ($) {
	'use strict';

	$(function () {
		if (typeof $.fn.select2 === 'undefined') {
			return;
		}

		// A board that has turned off AJAX gets the plain box, as the Send PM page does.
		if (typeof use_xmlhttprequest !== 'undefined' && use_xmlhttprequest != '1') {
			return;
		}

		// MyBB's translations of select2's own messages ("Please enter 2 or more
		// characters"), where the page has them: the front end does. The Admin CP loads
		// MyBB.select2() but not the strings, and with it every message select2 shows
		// throws, part-way through choosing a member - leaving the results open over the
		// form. MyBB's own Admin CP pages leave select2's English as it is, and so does this.
		if (
			typeof MyBB !== 'undefined' &&
			typeof MyBB.select2 === 'function' &&
			typeof lang !== 'undefined' &&
			typeof lang.select2_match !== 'undefined'
		) {
			MyBB.select2();
		}

		$('input[data-flair-members]').each(function () {
			var $input = $(this);

			$input.select2({
				placeholder: $input.attr('data-placeholder') || '',
				minimumInputLength: 2,
				multiple: true,
				ajax: {
					url: $input.attr('data-flair-members'),
					dataType: 'json',
					// One search when the typing stops, not one a keystroke: an answer to an
					// earlier keystroke arriving after a member was picked would open the
					// results again over the rest of the form.
					quietMillis: 250,
					data: function (term) {
						return { query: term };
					},
					results: function (data) {
						return { results: data };
					},
				},
				// The names already in the box - put back after a form with a mistake in
				// it - become chips. Typed without JavaScript they may be one per line.
				initSelection: function (element, callback) {
					var members = [];
					$.each(
						$(element)
							.val()
							.split(/[\r\n,]+/),
						function (index, name) {
							name = $.trim(name);
							if (name !== '') {
								members.push({ id: name, text: name });
							}
						}
					);
					callback(members);
				},
			});
		});
	});
})(jQuery);
