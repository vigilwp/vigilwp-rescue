/* VigilWP Rescue: what the owner sees. No library, no outside address, nothing stored but the key of this tab. */
(function () {
	'use strict';
	var app = document.getElementById('app'), here = location.pathname + location.search;
	var m = /k=([0-9a-f]{64})/.exec(location.hash), slot = 'vigilwp-rescue' + (/[?&]s=([0-9a-f]+)/.exec(location.search) || [])[1];
	var key = m ? m[1] : sessionStorage.getItem(slot), site = {}, before = null, last = null, tidied = null, answers = {};
	if (m) {
		sessionStorage.setItem(slot, key);
		var u = /u=([^&]+)/.exec(location.hash);
		if (u) { sessionStorage.setItem(slot + 'u', decodeURIComponent(u[1])); }
		history.replaceState(null, '', here);
	}
	try { site = JSON.parse(sessionStorage.getItem(slot + 'u') || '{}'); } catch (e) {}
	['admin', 'login'].forEach(function (k) { /* they came from WordPress, where a planted program could still change them: a password is only asked for at home */
		var top = /^(.*?\/)wp-(?:content|admin)\//.exec(location.pathname);
		if (site[k] && site[k].indexOf(location.origin + '/') !== 0) { site[k] = (top ? top[1] : '/') + (k === 'login' ? 'wp-login.php' : 'wp-admin/'); }
	});

	function el(tag, props, kids) {
		var n = document.createElement(tag);
		Object.keys(props || {}).forEach(function (k) {
			if (k === 'on') { n.addEventListener('click', props.on); } else if (k === 'text') { n.textContent = props.text; } else if (k === 'cls') { n.className = props.cls; } else { n.setAttribute(k, props[k]); }
		});
		(kids || []).forEach(function (c) { if (c) { n.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); } });
		return n;
	}
	function show(kids) { app.textContent = ''; kids.forEach(function (k) { if (k) { app.appendChild(k); } }); }
	function p(text, cls) { return el('p', { text: text, cls: cls || '' }); }
	function num(n) { return Number(n || 0).toLocaleString(L === 'fr' ? 'fr-CA' : 'en-CA'); }
	function wait(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }
	function fill(s) { var a = [].slice.call(arguments, 1), i = 0; return s.replace(/%(?:(\d)\$)?[sd]/g, function (x, n) { return a[n ? n - 1 : i++]; }); }

	document.getElementById('lang').addEventListener('click', function () {
		location.href = here.replace(/([?&]l=)\w+/, '$1' + (L === 'fr' ? 'en' : 'fr'));
	});

	/* one question to the server, patient with small servers */
	function call(data, tries) {
		data.key = key;
		return fetch(here, { method: 'POST', credentials: 'same-origin', cache: 'no-store', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) }).then(function (r) {
			return r.text().then(function (t) {
				var j = null;
				try { j = JSON.parse(t.slice(t.indexOf('{'))); } catch (e) {}
				if (r.status === 403 && j && j.error) { throw { closed: 1 }; }
				if (!j) { throw { bad: 1 }; }
				return j;
			});
		}).catch(function (e) {
			if (e.closed) { shut(); throw e; }
			tries = (tries || 0) + 1;
			if (tries > 5) { show([el('h1', { text: T.title }), p(T.stop)]); throw e; }
			data.start = 0;
			data.seconds = Math.max(1, 4 - tries);
			return wait(900 * tries).then(function () { return call(data, tries); });
		});
	}
	function run(job, start, seen) {
		return call({ do: job, start: start ? 1 : 0, answers: start ? answers : undefined }).then(function (r) {
			if (r.busy) { return wait(1500).then(function () { return run(job, 0, seen); }); }
			if (r.error) { /* no copy could be kept, so the work stopped there */
				show([el('h1', { text: T.disk_h }), p(T.disk_p), el('button', { text: T.part_try, on: function () { location.reload(); } })]);
				throw { stop: 1 };
			}
			seen(r);
			return r.done ? r : run(job, 0, seen);
		});
	}
	function progress(title, sub) {
		var bar = el('i'), line = p('', 'soft'), nums = el('div', { cls: 'nums' });
		show([el('h1', { text: title }), p(sub, 'soft'), el('div', { cls: 'bar' }, [bar]), line, nums]);
		return function (r) {
			bar.style.width = Math.max(3, Math.round(r.part * 100)) + '%';
			line.textContent = (T.steps[r.at] || '') + (r.share ? ' (' + Math.round(r.share * 100) + (L === 'fr' ? '\u00a0%)' : '%)') : '');
			counts(nums, r.count);
		};
	}
	function counts(box, c) {
		box.textContent = '';
		[['files', T.n_files], ['compared', T.n_compared], ['pages', T.n_pages], ['people', T.n_people]].forEach(function (x) {
			if (c[x[0]]) { box.appendChild(el('span', {}, [el('b', { text: num(c[x[0]]) }), x[1]])); }
		});
		return box;
	}

	/* how the site answers: the home page to a visitor, then WordPress behind it */
	function visit() {
		return Promise.all([home(), office()]).then(function (v) {
			if (!v[0]) { return null; }
			v[0].office = v[1];
			return v[0];
		});
	}
	function office() {
		return site.done ? fetch(site.done + '&alive=1', { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.status; }).catch(function () { return 0; }) : Promise.resolve(0);
	}
	function healthy(now) { return !!now && now.ok && !(before && before.office === 200 && now.office === 500); }
	function home() {
		return fetch((site.home || '/') + (/\?/.test(site.home || '') ? '&' : '?') + 'v=' + Date.now(), { credentials: 'omit', cache: 'no-store' }).then(function (r) {
			return r.text().then(function (t) {
				return { ok: r.status < 500 && !/critical error on this website|erreur critique sur ce site|<b>(?:Fatal|Parse) error<\/b>/i.test(t) && t.length > 60, status: r.status, size: t.length };
			});
		}).catch(function () { return null; }); // another address or no network: we cannot tell
	}

	/* ---------------------------------------------------------------- results */
	function amount(f) { return f.k === 'pages' ? f.x.ids.length : 1; }
	function why(f) { return (f.w || []).map(function (w) { return T.w[w] || w; }).join(' · '); }
	function label(f) {
		if (f.k === 'pages') { return num(f.x.ids.length) + ' ' + T.k.pages; }
		if (f.k === 'plugin' && f.x.title && f.x.title !== f.n) { return f.x.title + ' (' + f.n + ')'; }
		return f.n;
	}
	function details(f) {
		if (f.k === 'user') {
			return [f.x.mail, fill(T.since, String(f.x.since).slice(0, 10)), +f.x.posts > 1 ? fill(T.wrote, num(f.x.posts)) : T['wrote_' + (+f.x.posts || 0)]].join(' · ');
		}
		return '';
	}
	function pagesList(f) {
		if (!f.x.eg || (f.k !== 'pages' && f.k !== 'folder')) { return null; }
		var ul = el('ul'), all = f.x.eg.map(function (e) { return typeof e === 'string' ? e : e[1] + (e[2] ? ' (' + e[2] + ')' : ''); });
		all.slice(0, 4).forEach(function (t) { ul.appendChild(el('li', { text: t })); });
		if (all.length > 4) {
			var b = el('button', { cls: 'link', text: T.show_all, on: function () { all.slice(4).forEach(function (t) { ul.appendChild(el('li', { text: t })); }); b.remove(); } });
			return el('div', {}, [ul, b]);
		}
		return ul;
	}
	function sureCard(f) {
		var card = el('div', { cls: 'card bad' }), b;
		b = el('button', { cls: 'link', 'aria-pressed': 'false', text: T.keep, on: function () {
			var keep = answers[f.id] !== false;
			answers[f.id] = keep ? false : true;
			card.classList.toggle('off', keep);
			b.textContent = keep ? T.q_no : T.keep;
		} });
		if (answers[f.id] === false) { card.classList.add('off'); b.textContent = T.q_no; }
		card.appendChild(el('div', { cls: 'row' }, [el('div', {}, [
			el('div', { cls: 'tag', text: f.k === 'pages' ? '' : T.k[f.k] }), el('div', { cls: 'name', text: label(f) }), el('div', { cls: 'why', text: why(f) }), details(f) ? el('div', { cls: 'tag', text: details(f) }) : null, pagesList(f)
		]), b]));
		return card;
	}
	function askCard(f) {
		var q = f.k === 'user' ? T.q_user : f.k === 'plugin' ? T.q_plugin : (f.w || []).indexOf('makes_admin') > -1 ? T.q_maker : f.k === 'pages' ? fill(T.q_pages, num(f.x.ids.length)) : f.k === 'file' ? T.q_file : f.k === 'role' ? T.q_role : f.k === 'set' ? T.q_set : T.q_other;
		var yes = el('button', { cls: 'plain', 'aria-pressed': 'false', text: f.k === 'user' ? T.q_user_yes : T.q_yes }), no = el('button', { cls: 'plain', 'aria-pressed': 'false', text: f.k === 'user' ? T.q_user_no : T.q_no });
		function set(v) { answers[f.id] = v; yes.setAttribute('aria-pressed', v === false); no.setAttribute('aria-pressed', v === true); }
		yes.addEventListener('click', function () { set(false); });
		no.addEventListener('click', function () { set(true); });
		if (f.id in answers) { set(answers[f.id]); }
		return el('div', { cls: 'card ask' }, [el('h2', { text: q }), el('div', { cls: 'name', text: f.k === 'pages' ? '' : label(f) }), details(f) ? el('div', { cls: 'why', text: details(f) }) : null, el('div', { cls: 'why', text: why(f) }), f.k === 'cut' || f.k === 'original' ? el('div', { cls: 'why', text: f.k === 'cut' ? T.q_lines : T.q_original }) : null, pagesList(f), el('div', { cls: 'acts' }, [yes, no])]);
	}
	function group(title, list, card, folded) {
		if (!list.length) { return null; }
		var box = folded ? el('details', { cls: 'fold' }, [el('summary', {}, [title + ' ', el('b', { text: num(list.reduce(function (n, f) { return n + amount(f); }, 0)) })])]) : el('section', {}, [title ? el('h2', { text: title }) : null]);
		list.slice(0, 12).forEach(function (f) { box.appendChild(card(f)); });
		if (list.length > 12) {
			var b = el('button', { cls: 'link', text: T.show_all + ' (' + num(list.length) + ')', on: function () { list.slice(12).forEach(function (f) { box.insertBefore(card(f), b); }); b.remove(); } });
			box.appendChild(b);
		}
		return box;
	}
	function notes(r) {
		var out = [];
		(r.notes || []).forEach(function (n) { if (T.notes[n[0]]) { out.push(p(T.notes[n[0]] + (n[1] ? ' ' + n[1] : ''), 'soft')); } });
		return out.length ? el('section', {}, out) : null;
	}
	function updates(r) { return (r.notes || []).filter(function (n) { return n[0] === 'update'; }).map(function (n) { return n[1]; }).filter(function (v, i, a) { return a.indexOf(v) === i; }).join(', '); }
	function door(r) { return (r.notes || []).some(function (n) { return n[0] === 'open_door'; }) ? p(T.open_door) : null; } /* WordPress offers no update when a licence has expired */

	function unsaid(r) { return r.found.filter(function (f) { return f.s === 1 && !f.ok && f.d === undefined; }); }
	function results(r, more) {
		last = r;
		if (!more && r.found.some(function (f) { return f.ok; })) { return finished(r, null, 0); }
		var open = more ? unsaid(r) : r.found.filter(function (f) { return !f.ok; });
		var veiled = open.filter(function (f) { return f.s > 0 && f.w.indexOf('hidden_from_you') > -1; }); /* certain or not, the dashboard does not show it */
		var hidden = veiled.filter(function (f) { return f.s === 2; });
		var sure = open.filter(function (f) { return f.s === 2 && hidden.indexOf(f) < 0; });
		var odd = function (f) { return f.w.some(function (w) { return !/^(?:unknown|not_public|other_version|offline|not_a_plugin|changed|service_name|same_minute|robot_name|starts_alone|names_family|left_tool|never_in_\w+|encoded|maybe_\w+)$/.test(w); }); };
		var ask = open.filter(function (f) { return f.s === 1; }).sort(function (a, b) { return (veiled.indexOf(b) > -1) - (veiled.indexOf(a) > -1) || odd(b) - odd(a); });
		var maybe = ask.filter(odd).length;
		var me = open.filter(function (f) { return f.k === 'me'; });
		var total = sure.concat(hidden).reduce(function (n, f) { return n + amount(f); }, 0);
		var head = [], pick = function (ks) { return sure.filter(function (f) { return ks.indexOf(f.k) > -1; }); };
		if (veiled.length) { head.push(el('h1', { text: veiled.length === 1 ? T.hides_h1 : fill(T.hides_hn, num(veiled.length)) })); }
		if (total > hidden.length) { head.push(el(veiled.length ? 'h2' : 'h1', { text: total === 1 ? T.found_h1 : fill(T.found_hn, num(total)) })); }
		var unread = (r.notes || []).some(function (n) { return /^(?:no_database|no_core_list|passed_over)$/.test(n[0]); });
		if (!total && !veiled.length && !more) { head.push(el('h1', { text: maybe ? (maybe === 1 ? T.maybe_h1 : fill(T.maybe_hn, num(maybe))) : unread ? T.unread_h : T.clean_h }), maybe ? null : p(unread ? T.unread_p : T.clean_p, 'soft'), unread ? notes(r) : null); }
		Object.keys(r.cases || {}).forEach(function (c) { if (r.cases[c] === 'found' && T.case[c]) { head.push(p(T.case[c])); } });
		var hit = Object.keys(r.cases || {}).some(function (c) { return r.cases[c] === 'found'; });
		if (updates(r)) { head.push(el('div', { cls: 'card ask' }, [p(fill(hit ? T.update_now : T.exposed, updates(r))), door(r)])); }
		var act = total || ask.length ? el('div', { cls: 'big' }, [el('button', { text: T.go_clean, on: clean }), p(T.go_clean_s, 'soft')]) : null;
		show((more ? [] : head).concat([
			more ? null : counts(el('div', { cls: 'nums' }), r.count),
			group(T.g_hidden, hidden, sureCard),
			ask.length ? el('section', {}, [el('h2', { text: ask.length === 1 ? T.ask_h1 : fill(T.ask_hn, num(ask.length)) }), p(T.ask_sub, 'soft')]) : null,
			group('', ask, askCard),
			act,
			!act && !more && r.door ? way(r, 1) : null, /* nothing to take out and nobody to ask about: the owner still needs a way in */
			sure.length ? el('h2', { cls: 'top', text: T.will_go }) : null,
			group(T.g_people, pick(['user', 'role']), sureCard, 1),
			group(T.g_programs, pick(['file', 'plugin', 'original', 'cut', 'rules', 'unload', 'folder', 'snippet', 'off']), sureCard, 1),
			group(T.g_pages, pick(['pages', 'wash']), sureCard, 1),
			group(T.g_settings, pick(['washopt', 'forget', 'set', 'timer', 'trigger']), sureCard, 1),
			unread && !total && !veiled.length && !more ? null : notes(r), total || more ? null : proof(), total || more ? null : offer(), foot(r)
		]));
		if (me.length && veiled.length) { app.appendChild(p(T.me + (L === 'fr' ? '\u00a0: ' : ': ') + me[0].n, 'soft')); }
		window.scrollTo(0, 0);
	}

	/* ---------------------------------------------------------------- cleaning */
	function clean() {
		var see = progress(T.cleaning, T.cleaning_s), t0 = Date.now();
		visit().then(function (v) {
			before = v;
			return step(see);
		}).then(function (one) {
			if (!one.broken) { finished(one.r, one.now, 1); return; }
			/* One of the pieces holds the site together. Everything goes back, then the safe pieces leave first and the others one by one. */
			var risky = one.r.found.filter(function (f) { return f.ok && /^(?:themes|plugins|alone|config|root)$/.test(f.a) && f.k !== 'original'; }).slice(0, 30), stuck = [];
			see({ part: 0.1, at: 'careful', count: {} });
			return run('back', 1, function () {}).then(function () {
				risky.forEach(function (f) { answers[f.id] = false; });
				return step(function () {});
			}).then(function (two) {
				if (two.broken) { return run('back', 1, function () {}).then(tidy).then(function () { giveUp(two.r); }); }
				var line = risky.reduce(function (before2, f, i) {
					return before2.then(function () {
						see({ part: 0.1 + 0.9 * i / risky.length, at: 'careful', count: {} });
						answers = {};
						answers[f.id] = true;
						return step(function () {});
					}).then(function (x) {
						if (!x.broken) { return x; }
						stuck.push(f);
						answers[f.id] = false;
						return run('back', 1, function () {}).then(tidy).then(function () { return x; });
					});
				}, Promise.resolve(two));
				return line.then(function () { return call({ do: 'report', answers: answers }); }).then(function (r) {
					r.spent = Math.round((Date.now() - t0) / 100) / 10;
					finished(r, two.now, 1, stuck);
				});
			});
		}).catch(function () {});
	}
	/* one cleaning, then a look at the site as a visitor */
	function step(see) {
		return run('clean', 1, see).then(function (r) {
			last = r;
			see({ part: 1, at: 'end', count: {} });
			return tidy().then(function () { return again(3); }).then(function (now) {
				return { r: r, now: now, broken: !!(before && before.ok && now && !healthy(now)) };
			});
		});
	}
	function giveUp(r) { show([el('h1', { text: T.back_h }), p(T.back_p), offer(), foot(r)]); }
	function again(n) { return wait(1200).then(visit).then(function (v) { return v && !healthy(v) && n > 1 ? again(n - 1) : v; }); }
	/* WordPress forgets its own old copies */
	function tidy() {
		tidied = false;
		return site.done ? fetch(site.done, { method: 'POST', credentials: 'same-origin', cache: 'no-store', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: 'k=' + key }).then(function (r) { tidied = r.status === 200; }).catch(function () {}) : Promise.resolve();
	}
	function finished(r, now, fresh, stuck) {
		var out = r.found.filter(function (f) { return f.ok; }), n = out.reduce(function (t, f) { return t + amount(f); }, 0);
		var back = (r.notes || []).filter(function (x) { return x[0] === 'came_back'; }).map(function (x) { return x[1]; });
		var odd = fresh && before && now && now.size < before.size * 0.4;
		var gone = out.some(function (f) { return f.k === 'pages' || f.k === 'folder'; });
		var list = el('ul');
		out.forEach(function (f) { list.appendChild(el('li', { text: label(f) })); });
		var open = unsaid(r), left = back.length || stuck && stuck.length || r.failed && r.failed.length;
		var state = p(''), says = function (v) { state.textContent = v ? (v.ok ? T.answers : T.no_answer) : T.not_seen; };
		if (fresh) { says(now); } else { visit().then(says); }
		show([
			el('h1', { text: left ? T.almost_h : T.done_h }), p(fill(n === 1 ? T.done_1 : T.done_p, num(n), String(r.spent).replace('.', L === 'fr' ? ',' : '.'))), odd ? p(T.done_slow) : state,
			back.length ? el('div', { cls: 'card bad' }, [p(T.came_back), el('code', { text: back.join(', ') })]) : null,
			stuck && stuck.length ? el('div', { cls: 'card ask' }, [p(T.stuck), el('code', { text: stuck.map(label).join(', ') })]) : null,
			r.failed && r.failed.length ? el('div', { cls: 'card ask' }, [p(fill(T.failed, r.failed.length)), el('code', { text: r.found.filter(function (f) { return r.failed.indexOf(f.id) > -1; }).map(label).join(', ') })]) : null,
			open.length ? el('div', { cls: 'card ask' }, [p(open.length === 1 ? T.open_1 : fill(T.open_n, num(open.length))), el('button', { cls: 'plain', text: T.open_go, on: function () { results(r, 1); } })]) : null,
			fresh && tidied === false ? el('div', { cls: 'card ask' }, [p(T.cache_hand)]) : null,
			r.door ? way(r) : locks(r),
			el('section', { cls: 'card' }, [el('h2', { text: T.update_h }), p(T.update_p), updates(r) ? p(fill(T.update_now, updates(r))) : null, door(r), el('a', { cls: 'btn plain', href: (site.admin || '/wp-admin/') + 'update-core.php', target: '_blank', rel: 'noopener', text: T.update_link })]),
			proof(gone), offer(),
			el('section', {}, [el('details', {}, [el('summary', { text: T.show_all + ' (' + num(n) + ')' }), list]), p(T.done_more, 'soft top2')]),
			foot(r)
		]);
		window.scrollTo(0, 0);
	}
	function locks(r) {
		var box = el('section', { cls: 'card ok' }, [el('h2', { text: T.locks_h })]);
		function changed(x) {
			var hand = (x.notes || []).some(function (n) { return n[0] === 'keys_by_hand'; });
			box.textContent = '';
			[el('h2', { text: T.locks_h }), p(T.locks_done), hand ? p(T.keys_hand) : null, el('a', { cls: 'btn', href: (site.login || '/wp-login.php') + '?redirect_to=' + encodeURIComponent((site.admin || '/wp-admin/') + 'profile.php#password'), target: '_blank', rel: 'noopener', text: T.locks_link })].forEach(function (k) { if (k) { box.appendChild(k); } });
		}
		if (r.locked) { changed(r); return box; }
		var b = el('button', { text: T.locks_go, on: function () {
			b.disabled = true;
			run('locks', 1, function () {}).then(function (x) { tidy(); changed(x); }).catch(function () {});
		} });
		box.appendChild(p(T.locks_p));
		box.appendChild(b);
		return box;
	}
	/* for an owner who could not sign in: a new password, then new locks for everybody else */
	function way(r, alone) {
		var box = el('section', { cls: 'card ok' }), acts = el('div', { cls: 'acts' }), title = alone ? T.door_h.replace(/^1\. /, '') : T.door_h;
		function enter(uid) {
			[].forEach.call(acts.querySelectorAll('button'), function (b) { b.disabled = true; });
			call({ do: 'door', uid: uid }).then(function (me) {
				if (!me.login) { box.appendChild(p(T.door_no)); return; }
				return (r.failed && r.failed.length ? run('clean', 1, function () {}) : Promise.resolve()).then(function () {
					return run('locks', 1, function () {});
				}).then(tidy).then(function () {
					box.textContent = '';
					[el('h2', { text: title }), p(T.door_now), el('p', {}, [T.door_login + (L === 'fr' ? '\u00a0: ' : ': '), el('code', { cls: 'pass', text: me.login })]), el('p', {}, [T.door_pass + (L === 'fr' ? '\u00a0: ' : ': '), el('code', { cls: 'pass', text: me.pass })]), p(T.door_own, 'soft'), el('a', { cls: 'btn', href: (site.login || '/wp-login.php') + '?redirect_to=' + encodeURIComponent((site.admin || '/wp-admin/') + 'profile.php#password'), target: '_blank', rel: 'noopener', text: T.door_go })].forEach(function (k) { box.appendChild(k); });
				});
			}).catch(function () {});
		}
		r.found.forEach(function (f) {
			if ((f.k === 'user' || f.k === 'me') && !f.ok && f.d !== 1) { acts.appendChild(el('button', { cls: 'plain', text: f.n + (f.x.mail ? ' (' + f.x.mail + ')' : ''), on: function () { enter(f.x.uid); } })); }
		});
		acts.appendChild(el('button', { cls: 'plain', text: T.door_new, on: function () { enter(0); } }));
		[el('h2', { text: title }), p(T.door_p), acts].forEach(function (k) { box.appendChild(k); });
		return box;
	}
	function proof(gone) {
		var host = (site.home || location.origin).replace(/^https?:\/\//, '').replace(/[\/?#].*$/, '').replace(/^www\./, '');
		return el('section', { cls: 'card' }, [el('h2', { text: gone === undefined ? T.proof_h.replace(/^\d\. /, '') : T.proof_h }), p(T.proof_p), el('a', { cls: 'btn plain', href: (L === 'fr' ? 'https://vigilwp.ca/test-site-pirate#' : 'https://vigilwp.ca/en/hacked-site-test#') + host, target: '_blank', rel: 'noopener', text: T.proof_link }), gone && site.gone ? el('div', {}, [el('p', { text: T.gone_p, cls: 'soft top2' }), el('code', { text: site.gone })]) : null]);
	}
	function offer() {
		return el('section', { cls: 'card' }, [el('h2', { text: T.offer_h }), p(T.offer_p), el('p', {}, [el('a', { href: L === 'fr' ? 'https://vigilwp.ca/sauvetage#care' : 'https://vigilwp.ca/en/rescue#care', target: '_blank', rel: 'noopener', text: T.offer_care })]), el('p', {}, [el('a', { href: L === 'fr' ? 'https://vigilwp.ca/sauvetage#personne' : 'https://vigilwp.ca/en/rescue#person', target: '_blank', rel: 'noopener', text: T.offer_man })])]);
	}
	function sure(text, go) {
		return function (e) {
			var b = e.target, box = el('span', {}, [text + ' ', el('button', { cls: 'link', text: T.yes, on: function () { box.remove(); go(); } }), ' ', el('button', { cls: 'link', text: T.no, on: function () { box.replaceWith(b); } })]);
			b.replaceWith(box);
		};
	}
	function foot(r) {
		var copy = el('button', { cls: 'link', text: T.report, on: function () {
			var t = 'VigilWP Rescue · ' + (site.home || location.origin) + ' · ' + new Date().toISOString().slice(0, 16).replace('T', ' ') + ' UTC\n' + r.found.filter(function (f) { return f.s > 0; }).map(function (f) { return (f.ok ? '[x] ' : '[ ] ') + (f.s === 2 ? '' : '? ') + label(f) + ' — ' + why(f) + (f.x.time ? ' — ' + new Date(f.x.time * 1000).toISOString().slice(0, 16) : ''); }).join('\n');
			navigator.clipboard.writeText(t).then(function () { copy.textContent = T.report_ok; });
		} });
		var tell = el('button', { cls: 'link', text: T.tell, on: function () { navigator.clipboard.writeText(T.tell_text).then(function () { tell.textContent = T.report_ok; }); } });
		return el('div', { cls: 'end' }, [
			r.found.length ? copy : null, tell,
			r.undo ? el('button', { cls: 'link', text: T.undo, on: sure(T.undo_sure, undo) }) : null,
			r.undo ? el('button', { cls: 'link', text: T.erase, on: sure(T.erase_sure, function () {
				call({ do: 'erase' }).then(function () { show([el('h1', { text: T.erased_h }), p(T.erased)]); });
			}) }) : null,
			el('button', { cls: 'link', text: T.again, on: look })
		]);
	}
	function undo() {
		run('undo', 1, progress(T.undo, '')).then(function (r) { return Promise.resolve(tidy()).then(function () { undone(r); }); }).catch(function () {});
	}
	function undone(r) {
		var n = r.failed ? r.failed.length : 0;
		if (!n) { show([el('h1', { text: T.undone_h }), p(T.undone_p), el('button', { text: T.again, on: look })]); return; }
		show([el('h1', { text: T.part_h }), p(fill(T.part_p, num(n))), el('div', { cls: 'card ask' }, [el('code', { text: r.failed.slice(0, 30).join(', ') + (n > 30 ? '…' : '') })]), el('div', { cls: 'acts' }, [el('button', { text: T.part_try, on: undo }), el('button', { cls: 'plain', text: T.again, on: look })])]);
	}
	function look() {
		answers = {};
		run('scan', 1, progress(T.look, T.look_sub)).then(results).catch(function () {});
	}

	function shut() { show([el('h1', { text: T.title }), site.door ? el('p', {}, [el('a', { cls: 'btn', href: site.door + '?l=' + L, text: T.again })]) : p(T.closed)]); }
	if (!key) { shut(); return; }
	/* a page that was reloaded goes on from where it was */
	call({ do: 'report' }).then(function (r) {
		if (!r.job || (r.job === 'scan' && r.done && !m)) { return r.job ? results(r) : look(); }
		if (m && r.done && !r.undo) { return look(); }
		if (r.done) { return r.job === 'undo' && r.failed && r.failed.length ? undone(r) : results(r); }
		run(r.job, 0, progress(r.job === 'scan' ? T.look : T.cleaning, r.job === 'scan' ? T.look_sub : T.cleaning_s)).then(results).catch(function () {});
	}).catch(function () {});
})();
