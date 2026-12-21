/*
 * MyBB Flair Plugin - the dog tag.
 *
 * A small steel tag under each member's avatar (flair_postbit, flair_profile) grows into
 * the open tag, which lists their honours. Option A from the brief, "Gentle swing": the
 * small tag grows into the open tag while swinging a little on its chain, starting from
 * rest; closing shrinks it back with a small sway. The Web Animations API, no library.
 * A tag with no honours is a plain link and is left alone.
 *
 * Loaded on threads and profiles by flair_add_script(); styles in flair.css.
 */
(function () {
	'use strict';
	var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	var HOVER_OPEN_MS = 90,
		HOVER_CLOSE_MS = 260;
	var OPEN_MS = 380,
		SWING_DEG = 8,
		SWING_DECAY = 2.6,
		SWING_PERIOD_S = 0.9,
		SWING_S = 1.5;
	var SHRINK_MS = 300,
		SHRINK_DELAY_MS = 40,
		SWAY_DEG = 4,
		SWAY_S = 0.35;
	var all = [];

	function settled(list) {
		return Promise.all(
			list.filter(Boolean).map(function (a) {
				return a.finished.catch(function () {});
			})
		);
	}

	function setup(root) {
		if (root.dogtagReady) return null;
		root.dogtagReady = true;
		var small = root.querySelector('.dogtag__small');
		var panel = root.querySelector('.dogtag__panel');
		if (!small || !panel || small.tagName !== 'BUTTON' || typeof small.animate !== 'function')
			return null;
		var frame = panel.querySelector('.dogtag__frame');
		var right = root.classList.contains('dogtag--compact');
		var dir = right ? -1 : 1;
		var fades = [].slice.call(
			frame.querySelectorAll('.dogtag__list, .dogtag__desc, .dogtag__count')
		);
		var items = [].slice.call(frame.querySelectorAll('.dogtag__list li'));
		var desc = frame.querySelector('.dogtag__desc');
		var shadowSmall = getComputedStyle(root).getPropertyValue('--dogtag-shadow-small');
		var shadowBig = getComputedStyle(root).getPropertyValue('--dogtag-shadow-big');

		/* The ghost: a transparent copy of the small tag showing only its bars, laid over
		   the frame, so the bars stay put while the frame grows and fade as the list
		   comes in. */
		var ghost = small.cloneNode(true);
		ghost.className = 'dogtag__small dogtag__ghost';
		['aria-controls', 'aria-expanded', 'aria-label', 'data-label-show', 'data-label-hide'].forEach(
			function (name) {
				ghost.removeAttribute(name);
			}
		);
		ghost.setAttribute('aria-hidden', 'true');
		ghost.setAttribute('tabindex', '-1');
		ghost.style.opacity = '0';
		frame.insertBefore(ghost, frame.firstChild);
		frame.setAttribute('tabindex', '-1');

		var open = false,
			pinned = false,
			gen = 0,
			anims = [],
			timer = 0;
		function stop() {
			anims.forEach(function (a) {
				try {
					a.cancel();
				} catch (e) {}
			});
			anims = [];
		}
		function anim(el, frames, opts) {
			var a = el.animate(frames, opts);
			anims.push(a);
			return a;
		}
		function rotations(list) {
			return list.map(function (d) {
				return { transform: 'rotate(' + d * dir + 'deg)' };
			});
		}

		function pick(li) {
			items.forEach(function (x) {
				x.classList.toggle('is-current', x === li);
			});
			desc.textContent = li ? li.getAttribute('data-desc') : '';
		}
		pick(items[0]);

		function place() {
			/* Lay the panel's top corner exactly on the small tag's, so the frame's hole,
			   ID and unit line sit on the small tag's to the pixel. */
			var r = root.getBoundingClientRect(),
				s = small.getBoundingClientRect();
			panel.style.top = s.top - r.top + 'px';
		}

		/* Hiding the small tag while it has focus (it was just clicked, or opened from
		   the keyboard) would drop focus to the page, and focus leaving the tag closes
		   it - so focus moves to the open tag instead. */
		function hideSmall(hadFocus) {
			small.style.visibility = 'hidden';
			if (hadFocus) frame.focus({ preventScroll: true });
		}

		function mark(o) {
			open = o;
			root.classList.toggle('is-open', o);
			small.setAttribute('aria-expanded', String(o));
			panel.setAttribute('aria-hidden', String(!o));
			var label = small.getAttribute(o ? 'data-label-hide' : 'data-label-show');
			if (label) small.setAttribute('aria-label', label);
		}

		function doOpen() {
			if (open) return;
			all.forEach(function (c) {
				if (c !== api && c.isOpen()) c.close();
			}); /* one open tag at a time */
			var hadFocus = document.activeElement === small;
			++gen;
			stop();
			place();
			mark(true);
			var W = frame.offsetWidth,
				H = frame.offsetHeight,
				w = small.offsetWidth,
				h = small.offsetHeight;
			hideSmall(hadFocus);
			if (reduce) return;
			anim(
				frame,
				[
					{ width: w + 'px', height: h + 'px', boxShadow: shadowSmall },
					{ width: W + 'px', height: H + 'px', boxShadow: shadowBig },
				],
				{ duration: OPEN_MS, easing: 'cubic-bezier(.2,.8,.2,1)', fill: 'both' }
			);
			anim(ghost, [{ opacity: 1 }, { opacity: 0 }], { duration: 150, delay: 60, fill: 'both' });
			fades.forEach(function (el) {
				anim(el, [{ opacity: 0 }, { opacity: 1 }], {
					duration: 200,
					delay: OPEN_MS * 0.4,
					fill: 'both',
				});
			});
			/* Swing from rest: a damped sine, sampled at 60fps. */
			var sw = [];
			for (var i = 0; i <= SWING_S * 60; i++) {
				var t = i / 60;
				sw.push(
					SWING_DEG * Math.exp(-SWING_DECAY * t) * Math.sin((2 * Math.PI * t) / SWING_PERIOD_S)
				);
			}
			sw.push(0);
			anim(panel, rotations(sw), { duration: (sw.length * 1000) / 60, fill: 'both' });
		}

		function doClose(refocus) {
			if (!open) return;
			var my = ++gen;
			mark(false);
			pinned = false;
			var finish = function () {
				if (my !== gen) return;
				small.style.visibility = '';
				stop();
				if (refocus) small.focus();
			};
			if (reduce) {
				finish();
				return;
			}
			var W = frame.offsetWidth,
				H = frame.offsetHeight,
				w = small.offsetWidth,
				h = small.offsetHeight;
			stop();
			root.classList.add('is-open'); /* keep the panel visible while it closes */
			var out = [];
			fades.forEach(function (el) {
				out.push(anim(el, [{ opacity: 1 }, { opacity: 0 }], { duration: 110, fill: 'forwards' }));
			});
			out.push(
				anim(ghost, [{ opacity: 0 }, { opacity: 1 }], {
					duration: 150,
					delay: 120,
					fill: 'forwards',
				})
			);
			out.push(
				anim(
					frame,
					[
						{ width: W + 'px', height: H + 'px', boxShadow: shadowBig },
						{ width: w + 'px', height: h + 'px', boxShadow: shadowSmall },
					],
					{
						duration: SHRINK_MS,
						delay: SHRINK_DELAY_MS,
						easing: 'cubic-bezier(.6,0,.4,1)',
						fill: 'forwards',
					}
				)
			);
			var sw = [];
			for (var i = 0; i <= SWAY_S * 60; i++) {
				sw.push(-SWAY_DEG * Math.sin((Math.PI * (i / 60)) / SWAY_S));
			}
			sw.push(0);
			out.push(
				anim(panel, rotations(sw), {
					duration: (sw.length * 1000) / 60,
					delay: SHRINK_DELAY_MS,
					fill: 'forwards',
				})
			);
			settled(out).then(function () {
				if (my !== gen) return;
				root.classList.remove('is-open');
				finish();
			});
		}

		/* Hover (mouse only): open after a short pause, close a little after leaving both
		   the tag and the open tag. Click or tap pins it open; a click on the open tag
		   (not on a row or the ID), a click outside, or Escape closes it. */
		function hoverIn() {
			clearTimeout(timer);
			if (!open) timer = setTimeout(doOpen, HOVER_OPEN_MS);
		}
		function hoverOut() {
			clearTimeout(timer);
			if (!pinned)
				timer = setTimeout(function () {
					doClose(false);
				}, HOVER_CLOSE_MS);
		}
		root.addEventListener('pointerenter', function (e) {
			if (e.pointerType === 'mouse') hoverIn();
		});
		root.addEventListener('pointerleave', function (e) {
			if (e.pointerType === 'mouse') hoverOut();
		});
		small.addEventListener('click', function (e) {
			e.stopPropagation();
			clearTimeout(timer);
			if (open && pinned) doClose(false);
			else {
				pinned = true;
				doOpen();
			}
		});
		frame.addEventListener('click', function (e) {
			if (e.target.closest('a')) return; /* the ID links to the member's Legion page */
			e.stopPropagation();
			clearTimeout(timer);
			doClose(true);
		});
		items.forEach(function (li) {
			['pointerenter', 'focus'].forEach(function (ev) {
				li.addEventListener(ev, function () {
					pick(li);
				});
			});
			li.addEventListener('click', function (e) {
				e.stopPropagation();
				pick(li);
			});
		});
		root.addEventListener('focusout', function (e) {
			if (open && !root.contains(e.relatedTarget)) doClose(false);
		});

		var api = {
			root: root,
			isOpen: function () {
				return open;
			},
			close: function (refocus) {
				doClose(!!refocus);
			},
		};
		return api;
	}

	function scan(scope) {
		[].forEach.call(scope.querySelectorAll('[data-dogtag]'), function (root) {
			var c = setup(root);
			if (c) all.push(c);
		});
	}

	function init() {
		scan(document);
		/* A post added without a reload (quick reply) brings its own tags. */
		if (window.MutationObserver) {
			new MutationObserver(function (records) {
				records.forEach(function (r) {
					[].forEach.call(r.addedNodes, function (node) {
						if (node.nodeType === 1) {
							if (node.matches('[data-dogtag]')) {
								var c = setup(node);
								if (c) all.push(c);
							}
							scan(node);
						}
					});
				});
			}).observe(document.body, { childList: true, subtree: true });
		}
	}
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
	else init();
	document.addEventListener('click', function () {
		all.forEach(function (c) {
			if (c.isOpen()) c.close(false);
		});
	});
	document.addEventListener('keydown', function (e) {
		if (e.key !== 'Escape') return;
		all.forEach(function (c) {
			if (c.isOpen()) c.close(c.root.contains(document.activeElement));
		});
	});
})();
