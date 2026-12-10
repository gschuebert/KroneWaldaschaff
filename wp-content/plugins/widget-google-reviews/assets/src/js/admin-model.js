/*
 * The widget's look as the editors handle it: card variables as the card controls' values, a theme copied into a widget,
 * the look of an older widget written in the current model, and the dark look. Pure functions over option objects and the
 * style_vars text; the gallery and the builder call them, the themes.json generator runs them in node.
 */
const GRW_MODEL = (function () {
    'use strict';

    // The option keys of older widgets that a layout string replaces; a save that carries the string drops them.
    const LEGACY_KEYS = ['card_style', 'header_center', 'header_hide_photo', 'header_hide_name', 'header_show_scale', 'header_platform', 'header_order',
        'header_bold_count', 'header_short_count', 'header_hide_grade', 'hide_based_on', 'hide_writereview',
        'badge_logo_hide', 'badge_based_hide', 'badge_onestar', 'badge_compact', 'badge_order', 'badge_dot', 'badge_author_hide', 'badge_toprated', 'badge_icon'];

    // The card controls' values of the Classic card: what a control shows for a variable the widget does not set.
    const LIGHT = {bg: 'color', bg1: '#f4f4f4', bg2: '#ffffff', angle: 135, border: false, borderColor: '#dddddd', shadow: 'none', radius: 8, band: '#f1f1f1',
        divider: '#e2e2e2', stars: '#fb8e28', starSize: 20, name: '#154fc1', text: '#222222', date: '#555555', photo: 44, gray: false, lines: '5'};
    // "Dark background" on a light card: a solid dark fill that holds on any site, light lines and words; the bar's plate darkens with it.
    const DARK = {bg: 'color', bg1: '#383e45', borderColor: '#4c535b', band: '#41474e', divider: '#4c535b', name: '#eeeeee', text: '#ececec', date: '#bbbbbb'};
    const DARK_PLATE = '#383e45', LIGHT_PLATE = '#ffffff';

    const pairs = str => String(str || '').split(';').reduce((o, p) => {
        const i = p.indexOf(':');
        if (i > 0) o[p.slice(0, i).trim()] = p.slice(i + 1).trim();
        return o;
    }, {});
    const text = vars => Object.keys(vars).map(n => n + ':' + vars[n] + ';').join('');

    const gradient = v => { const g = /^linear-gradient\((\d{1,3})deg, (#[0-9a-f]{6}), (#[0-9a-f]{6})\)$/i.exec(v); return g && +g[1] <= 360 ? g : null; };

    // The card variables of the controls' values, the ones a theme in themes.json holds.
    function cardVars(s, shadows) {
        const bg = s.bg === 'none' ? 'transparent' : s.bg === 'gradient' ? 'linear-gradient(' + s.angle + 'deg, ' + s.bg1 + ', ' + s.bg2 + ')' : s.bg1;
        return {
            // An unfilled tail would show the bubble's border line across its base.
            '--card-bg': bg, '--card-tail': s.bg === 'none' && s.border ? s.borderColor : bg, '--card-br': s.border ? '1px solid' : 'none',
            '--card-br-color': s.borderColor, '--card-shadow': shadows[s.shadow] || 'none', '--card-radius': s.radius + 'px',
            '--card-band-bg': s.band, '--card-sep-color': s.divider, '--card-star-color': s.stars, '--card-star-size': s.starSize + 'px',
            '--name-color': s.name, '--card-color': s.text, '--time-color': s.date, '--card-img-size': s.photo + 'px', '--img-filter': s.gray ? 'grayscale(1)' : 'none',
            '--card-text-lines': s.lines
        };
    }
    const CARD_VARS = Object.keys(cardVars(LIGHT, {}));

    // The controls' values back from the variables v, over the values s.
    function cardRead(v, s, shadows) {
        const px = k => parseInt(v[k], 10), g = gradient(v['--card-bg'] || '');
        if (g) Object.assign(s, {bg: 'gradient', angle: +g[1], bg1: g[2], bg2: g[3]});
        else if (v['--card-bg']) Object.assign(s, v['--card-bg'] === 'transparent' ? {bg: 'none'} : {bg: 'color', bg1: v['--card-bg']});
        if (v['--card-br']) s.border = v['--card-br'] === '1px solid';
        if (v['--card-shadow']) s.shadow = Object.keys(shadows).find(k => shadows[k] === v['--card-shadow']) || s.shadow;
        if (v['--img-filter']) s.gray = v['--img-filter'] !== 'none';
        if (v['--card-text-lines']) s.lines = v['--card-text-lines'];
        [['borderColor', '--card-br-color'], ['band', '--card-band-bg'], ['divider', '--card-sep-color'], ['stars', '--card-star-color'],
            ['name', '--name-color'], ['text', '--card-color'], ['date', '--time-color']].forEach(([k, n]) => { if (v[n]) s[k] = v[n]; });
        [['radius', '--card-radius'], ['starSize', '--card-star-size'], ['photo', '--card-img-size']].forEach(([k, n]) => { if (v[n]) s[k] = px(n); });
        return s;
    }

    // The card controls' values of a widget: its own variables over the Classic ones.
    const skinOf = (styleVars, shadows) => cardRead(pairs(styleVars), Object.assign({}, LIGHT), shadows);

    // style_vars with every card variable set from the skin; what else it holds stays.
    function withCard(styleVars, skin, shadows) {
        const v = pairs(styleVars);
        CARD_VARS.forEach(n => { delete v[n]; });
        return text(Object.assign(v, cardVars(skin, shadows)));
    }

    const lum = hex => { const n = parseInt(String(hex).slice(1, 7), 16); return ((n >> 16) * 299 + (n >> 8 & 255) * 587 + (n & 255) * 114) / 255000; };

    /*
     * "Dark background" on and off over style_vars. On: a light card takes the dark fill and lines, a transparent one keeps its
     * background and takes the light words, a card that is dark already stays; near-black stars turn light; a bar plate darkens.
     * Off: the text as it was before dark went on (snapshot), or the Classic light values when there is none.
     */
    function dark(styleVars, on, shadows, snapshot) {
        if (!on) {
            if (snapshot != null) return snapshot;
            const s = skinOf(styleVars, shadows);
            if (s.bg === 'color' && s.bg1 === DARK.bg1) Object.assign(s, {bg1: LIGHT.bg1});
            Object.keys(DARK).forEach(k => { if (k !== 'bg' && k !== 'bg1' && s[k] === DARK[k]) s[k] = LIGHT[k]; });
            if (s.stars === DARK.name) s.stars = LIGHT.stars;
            return plate(withCard(styleVars, s, shadows), LIGHT_PLATE);
        }
        const s = skinOf(styleVars, shadows);
        if (!(s.bg === 'color' && lum(s.bg1) < .3)) {
            Object.assign(s, DARK, s.bg === 'none' ? {bg: 'none'} : {});
            if (lum(s.stars) < .3) s.stars = DARK.name;
        }
        return plate(withCard(styleVars, s, shadows), DARK_PLATE);
    }
    // A design's white plate follows the dark switch and comes back; a plate switched off, or one of the builder's own colour, is left alone.
    const plate = (sv, color) => sv.replace(/--slider-head-card-bg:\s*(#ffffff|#383e45)(?=;)/, '--slider-head-card-bg:' + color);

    /* ------------------------------------------------------------ themes */

    // The theme copied into the options: its opts replace the same keys, its vars the same declarations; the rest of the widget stays.
    // The flags a layout string replaces go, so an older widget picking a theme is in the current model.
    function applyTheme(options, theme) {
        const o = Object.assign({}, options, theme.opts);
        LEGACY_KEYS.forEach(k => { delete o[k]; });
        const v = pairs(o.style_vars);
        Object.keys(theme.vars || {}).forEach(n => { delete v[n]; });
        o.style_vars = text(v) + text(theme.vars || {});
        return o;
    }

    // Whether the options still carry the theme: every opt and var of the theme with its value, except the vars in ignore.
    const hasTheme = (options, theme, ignore) => {
        const v = pairs(options.style_vars);
        return Object.keys(theme.opts).every(k => String(options[k]) === String(theme.opts[k])) &&
            Object.keys(theme.vars || {}).every(n => (ignore && ignore.includes(n)) || v[n] === theme.vars[n]);
    };

    const defaultTheme = (themes, mode) => themes.find(t => t.opts.view_mode === mode) || null;

    /* ------------------------------------------------------------ older widgets */

    // The rating header of the header flags as a layout string; wide = the slider's and grid's header, where the button sits beside the column.
    function headerLayout(o, wide) {
        const attrs = list => list.filter(Boolean).length ? '{' + list.filter(Boolean).join(',') + '}' : '';
        const part = {
            scale: o.header_show_scale ? 'scale' : '',
            name: o.header_hide_name ? '' : 'name',
            stars: 'stars' + (o.header_hide_grade ? '{nonum}' : ''),
            based: o.hide_based_on ? '' : 'based' + attrs([o.header_short_count && 'short', o.header_bold_count && 'bold']),
            platform: o.header_platform ? 'powered{short}' : ''
        };
        const def = ['scale', 'name', 'stars', 'based', 'platform'], seen = [];
        const lines = [];
        String(o.header_order || '').split(',').concat(def).forEach(g => {
            const keys = g.split('+').map(s => s.trim()).filter(k => def.includes(k) && !seen.includes(k));
            seen.push(...keys);
            const parts = keys.map(k => part[k]).filter(Boolean);
            if (parts.length) lines.push(parts.join('+'));
        });
        if (!o.header_platform) lines.push('powered');
        const write = !o.hide_writereview, photo = !o.header_hide_photo;
        if (o.header_center) return canonical('{center}' + (photo ? ['photo'] : []).concat(lines, write ? ['write'] : []).join(','));
        if (write && !wide) lines.push('write');
        const col = lines.join(',');
        if (photo) return canonical('photo(' + col + ')' + (write && wide ? '+~+write' : ''));
        return canonical(write && wide ? (lines.length > 1 ? '(' + col + ')' : col) + '+~+write' : col);
    }

    // The engine's one spelling of a layout, so a converted widget matches its design in the gallery.
    const canonical = str => rpi.Card.serialize(rpi.Card.parse(str, 'rating'));

    // The live badge of the badge flags as a layout string.
    function badgeLayout(o) {
        const compact = !!o.badge_compact || !!o.badge_bar;
        const attrs = list => list.filter(Boolean).length ? '{' + list.filter(Boolean).join(',') + '}' : '';
        const icon = o.badge_icon === undefined ? 'medal' : o.badge_icon;
        const head = ['stars' + attrs([compact && !o.badge_logo_hide && 'logo', o.badge_onestar && 'one', o.badge_order === 'stars' && 'first']),
            !o.badge_based_hide && 'count' + (o.badge_dot ? '{dot}' : ''),
            o.badge_toprated && 'label{dot' + (icon ? ',icon:' + icon : '') + '}'].filter(Boolean).join('+');
        const phrase = 'phrase' + (o.badge_author_hide ? '{noauthor}' : '');
        // A bar keeps the rating as one group beside the phrase, so the phrase moves under it whole when the bar is narrow.
        const body = o.badge_bar ? '(' + head + ')+' + phrase : head + ',' + phrase;
        return canonical(!compact && !o.badge_logo_hide ? 'logo+(' + body + ')' : body);
    }

    // The header of a slider beside its reviews, of a list and of a rating is a column; above or below the reviews and on a grid it is wide.
    const wideHeader = o => o.view_mode === 'grid' || o.view_mode === 'slider' && String(o.slider_head_pos || '2') !== '2';

    // The look of an older slider or grid card in the card controls' values (public-main.css: --rev-color, --rev-bg, --text-color,
    // --star-color, grw-round, grw-shadow, wp-dark; the options missing from old widgets are Core's defaults).
    function standardSkin(o, shadows) {
        const v = pairs(o.style_vars), s = Object.assign({}, LIGHT, o.dark_theme ? {bg: 'none', text: '#ececec', date: '#bbbbbb'} : {});
        // Widgets saved before the card background checkbox hid the background by making the card colour itself transparent.
        if (o.hide_backgnd || v['--rev-color'] === 'transparent' || (v['--rev-bg'] || (o.dark_theme ? 'transparent' : '')) === 'transparent') s.bg = 'none';
        else Object.assign(s, {bg: 'color', bg1: v['--rev-color'] || (o.dark_theme ? '#ffffff14' : s.bg1)});
        s.radius = o.show_round ? 8 : 0;
        s.shadow = o.show_shadow ? 'grw' : 'none';
        if (v['--text-color']) s.text = v['--text-color'];
        if (v['--star-color']) s.stars = v['--star-color'];
        if (v['--name-color']) s.name = v['--name-color'];
        // Its fixed text height in lines of the Standard card's 24px, plus the line "read more" takes in a cut text: the 100px default is
        // five. A height such as auto or 100% showed the whole text; one the browser ignored left the default.
        const h = String(o.slider_text_height || '').trim().toLowerCase(), n = /^(\d*\.?\d+)(px|r?em)?$/.exec(h);
        if (n && +n[1] > 0) s.lines = String(Math.min(8, Math.max(2, Math.round(n[1] * (n[2] && n[2] !== 'px' ? 16 : 1) / 24) + 1)));
        else if (/^(auto|unset|initial|inherit|revert|(min-|max-|fit-)content|\d*\.?\d+%)$/.test(h)) s.lines = 'none';
        return s;
    }

    /*
     * An older widget in the current model: a card preset becomes the card's own layout and variables, the Standard card the
     * Classic look, the header and badge flags a rating layout. cfg: {legacy: {id: {layout, vars}}, themes, shadows}.
     * A widget that is in the model already comes back as it is.
     */
    function convert(options, cfg) {
        const o = Object.assign({}, options);
        const mode = o.view_mode || 'list';
        const cards = mode === 'slider' || mode === 'grid';
        const preset = cards && cfg.legacy[o.card_style];
        if (preset) {
            o.card_layout = o.card_layout || preset.layout;
            o.style_vars = text(Object.assign({}, preset.vars, pairs(o.style_vars)));
        } else if (cards && !o.card_layout) {
            const def = defaultTheme(cfg.themes, mode);
            o.card_layout = def ? def.opts.card_layout : '';
            o.style_vars = withCard(o.style_vars, standardSkin(o, cfg.shadows), cfg.shadows);
        }
        if (!o.rating_layout) o.rating_layout = mode === 'badge' ? badgeLayout(o) : headerLayout(o, wideHeader(o));
        // Before card presets every button label was white; the card header's outlined button reads --btn-txt-color.
        const v = pairs(o.style_vars);
        if (!o.card_style && v['--btn-color'] && !v['--btn-txt-color']) o.style_vars = text(Object.assign(v, {'--btn-txt-color': '#ffffff'}));
        // Unnamed controls of the old builder saved under these keys.
        LEGACY_KEYS.concat(['', 'null']).forEach(k => { delete o[k]; });
        return o;
    }

    // Whether the options are an older widget's, which the editors convert on open.
    const isLegacy = o => LEGACY_KEYS.some(k => k in o) || !o.rating_layout || ((o.view_mode === 'slider' || o.view_mode === 'grid') && !o.card_layout);

    /* ------------------------------------------------------------ rating layout helpers for the controls */

    // The element's node in a parsed model, or null.
    function find(model, el) {
        let hit = null;
        const walk = n => { if (n.el === el) hit = n; else if (n.items) n.items.forEach(walk); };
        model.sections.forEach(c => c.items.forEach(walk));
        return hit;
    }
    // The attr of an element of the layout string: read (value or undefined) and set (true, a value, or false to drop it).
    function attr(layout, kind, el, name, value) {
        const model = rpi.Card.parse(layout, kind), n = find(model, el);
        if (value === undefined) return n && n.attrs ? n.attrs[name] : undefined;
        if (!n) return layout;
        n.attrs = n.attrs || {};
        if (value === false) delete n.attrs[name]; else n.attrs[name] = value;
        return rpi.Card.serialize(rpi.Card.normalize(model));
    }
    const has = (layout, kind, el) => { const n = find(rpi.Card.parse(layout, kind), el); return !!n && !n.hidden; };
    const out = model => rpi.Card.serialize(rpi.Card.normalize(model));

    // The layout without the element; a section left with one group opens that group into its lines.
    function drop(layout, kind, el) {
        const model = rpi.Card.parse(layout, kind);
        const walk = n => {
            if (!n.items) return;
            n.items = n.items.filter(c => c.el !== el);
            n.items.forEach(walk);
        };
        model.sections.forEach(walk);
        // Normalized first: a row left with the group alone has become the group by then.
        const tidy = rpi.Card.parse(out(model), kind);
        tidy.sections.forEach(c => { if (c.items.length === 1 && c.items[0].group) c.items = c.items[0].items; });
        return out(tidy);
    }
    // The element in front of everything: a row of it and the first section's lines as one group beside it.
    function lead(layout, kind, el) {
        const model = rpi.Card.parse(drop(layout, kind, el), kind);
        const c = model.sections[0];
        c.items = [{dir: 'row', items: [{el}, {dir: 'col', group: true, items: c.items}]}];
        return out(model);
    }
    // The element right after another, on its line; without that other element, at the end of the first line.
    function after(layout, kind, el, prev) {
        const model = rpi.Card.parse(drop(layout, kind, el), kind);
        let done = false;
        const walk = n => {
            if (!n.items || done) return;
            const k = n.items.findIndex(c => c.el === prev);
            if (k >= 0) {
                // In a row it joins the row; a column line becomes a row of the two.
                if (n.dir === 'row') n.items.splice(k + 1, 0, {el});
                else n.items[k] = {dir: 'row', items: [n.items[k], {el}]};
                done = true;
                return;
            }
            n.items.forEach(walk);
        };
        model.sections.forEach(walk);
        if (!done) {
            const first = model.sections[0].items[0];
            if (first.dir === 'row') first.items.push({el});
            else model.sections[0].items[0] = {dir: 'row', items: [first, {el}]};
        }
        return out(model);
    }

    /* ------------------------------------------------------------ a theme written by an AI chat */

    // Each with its test and the words for the chat; a value other than true or false is tested as the string a save stores.
    const one = (...xs) => [v => xs.includes(v), xs.map(x => JSON.stringify(x)).join(' or ')];
    const int = (min, max, words) => [v => /^\d+$/.test(v) && +v >= min && +v <= max, words || 'a whole number from ' + min + ' to ' + max];
    const BOOL = one(true, false);
    const LAYOUTS = ['slider', 'grid', 'list', 'rating', 'badge'], CARDS = ['slider', 'grid'], ALL = LAYOUTS.join(' ');

    // The options a code may set, in the prompt's groups: a group's name and layouts, then each option's test, its line in the prompt and its own layouts where they differ.
    const CODE_GROUPS = [
        ['Look', 'slider grid list rating', {
            view_mode: [one(...LAYOUTS), '"slider" shows review cards in one row that moves, "grid" in rows that stand still, "list" the reviews one under another without cards, "rating" the rating header alone, "badge" a small plate with the rating. Send it only in the code that switches the layout the first message names, and leave it out of the codes after it: left out, the layout stays as it is. When you switch between a badge and another layout, leave out the old layout\'s options (the options of every layout stay unless the code names them); between a slider, a grid, a list and a rating they may stay. Write the layout strings for the new layout: a grid\'s header is a wide row, so rewrite a header made as a narrow column (slider_head_pos "2") as a wide row; a badge\'s rating_layout is the badge itself (BADGES below)', ALL],
            slider_head_pos: [one('1', '2', '3'), '"1" the header above the cards, "2" beside the cards as a narrow column (a grid draws it above), "3" below the cards', 'slider grid'],
            header_hide_social: [BOOL, 'true removes the whole rating header'],
            star_icon: [one('star', 'tile', 'round'), '"tile" draws every star white in a square of the star colour, "round" in a circle, "star" an outline star. Leave it out for plain stars', ALL],
            dark_theme: [BOOL, 'true when the page behind the widget is dark, false when it is light. Leave it out when you do not know: the plugin keeps what the owner has set. On a dark page give the header light colours, the card a dark fill or none, and a band a dark colour too']
        }],
        ['Slider', 'slider', {
            slider_autoplay: [one(false, true, 'continuous'), 'false stands still, true turns a whole row of cards at a time (as many as stand in the row; one card at a time cannot be set, a row of one card does it on a narrow widget), "continuous" moves all the time as one band'],
            slider_speed: [int(1, 10), '1 to 10, the seconds a row stays with true; with "continuous" the seconds the band takes to pass one card'],
            slider_mousestop: [BOOL, 'false keeps it moving under the mouse'],
            slider_loop: [BOOL, 'true puts the first card after the last one, with no scroll back (the "continuous" band always loops)'],
            slider_hide_dots: [BOOL, 'true hides the slider\'s dots'],
            slider_hide_prevnext: [BOOL, 'true hides the slider\'s arrows']
        }],
        ['Columns', 'slider grid', {
            slider_breakpoints: [[v => /^\d{3,4}:([1-9]|1[0-2])(,\d{3,4}:([1-9]|1[0-2]))*$/.test(v), 'width:columns pairs, such as "1200:3,768:2,480:1"'], 'how many cards stand in a row by the widget\'s width, "width:columns" pairs, such as "1200:3,768:2,480:1": a widget narrower than 1200px shows 3 cards, narrower than 768px 2, narrower than 480px 1. Widths are 100 to 4000, columns 1 to 12. Leave it out for as many cards as the width holds']
        }],
        ['Reviews', 'slider grid list rating', {
            rating_popup: [BOOL, 'true makes the rating a button that opens its reviews in a popup, and only then do the other options of this group work on a rating', 'rating'],
            pagination: [int(0, 100, 'a whole number from 1 to 100, or 0 for all'), 'the reviews shown before "More reviews": 1 to 100, or 0 for all', 'grid list'],
            text_size: [int(0, 5000), 'the characters before "read more", 1 to 5000; 0 or left out: a long text folds after a few lines (on a card, its --card-text-lines) and "read more" opens the rest'],
            more_popup: [BOOL, 'true makes "read more" open a popup with all reviews, scrolled to that one, instead of opening the text in the card', 'slider grid'],
            short_last_name: [BOOL, 'true shows "Anna S." instead of the whole last name, on a badge in its popup', ALL],
            anonym_avatar: [BOOL, 'true draws the first letter of the name on a coloured circle instead of the reviewer\'s photo, on a badge in its popup', ALL],
            min_letter: [BOOL, 'true hides the reviews that have stars but no text', ALL],
            reviews_limit: [int(0, 10000), 'the most reviews to load, 1 to 10000; 0 or left out: all', ALL],
            media: [BOOL, 'false hides the photos people added to their reviews'],
            reply: [BOOL, 'false hides the owner\'s responses'],
            reviewer_avatar_size: [one('56', '128', '256'), 'the photo file loaded, which does not change the size drawn (on a card that is --card-img-size): "56", "128" (sharp on Retina screens) or "256"']
        }],
        ['Links and loading', ALL, {
            disable_biz_link: [BOOL, 'true: the business name in the header or the badge is not a link to Google'],
            open_link: [BOOL, 'false opens the links in the same tab'],
            nofollow_link: [BOOL, 'false drops rel="nofollow" from the links'],
            google_def_rev_link: [BOOL, 'true uses Google\'s standard reviews link, for a place whose direct link does not open'],
            lazy_load_img: [BOOL, 'false loads every image at once'],
            aria_label: [BOOL, 'true adds spoken labels for screen readers to the stars and links'],
            cache: [one('1', '3', '6', '12', '24', '48', '168', ''), 'the hours the widget keeps its reviews ready before it reads them again from the site\'s database, which does not make Google send new reviews sooner. "" reads them on every page view and slows the page: send it only when the owner insists. Otherwise "1", "3", "6", "12", "24", "48" or "168"']
        }],
        ['Badge', 'badge', {
            badge_pos: [one('right', 'left', 'top-right', 'top-left', 'top', 'bottom', 'embed'), 'where it stands. A badge takes a corner of the screen or "embed", a bar the "top" or "bottom" edge of the screen or "embed": "right" is the bottom right corner, "left" the bottom left, then "top-right" and "top-left"; "embed" stands in the page, where its shortcode or block is'],
            badge_bar: [BOOL, 'true makes it a bar that runs across the edge instead of a badge, with its rating_layout in the bar form (BADGES below)'],
            badge_tone: [one('light', 'dark', 'glass', 'glass-dark'), 'its colours (a badge has no dark_theme: on a dark page give it "dark" or "glass-dark"): "light", "dark", "glass" (a light see-through plate that blurs the page behind it) or "glass-dark"'],
            badge_size: [[v => /^\d+(\.[05])?$/.test(v) && +v >= 11 && +v <= 20, 'a number from 11 to 20, in steps of 0.5'], 'the text size in px, 11 to 20, in steps of 0.5; every part of the badge grows with it. Left out: 13'],
            badge_width: [[v => v === 'auto' || /^\d+$/.test(v) && +v >= 80 && +v <= 480, '"auto" or a whole number from 80 to 480'], '"auto" fits it to its first line; a number from 80 to 480 is the width in px, of the plate on a badge and of the phrase column on a bar. Left out: about 320px'],
            badge_interval: [int(3, 15), 'the seconds each phrase of the second line stays, 3 to 15. Left out: 6'],
            badge_close: [BOOL, 'true adds a close button that hides it for the rest of the visit'],
            hide_float_badge: [BOOL, 'true hides it on screens narrower than 768px, unless it is "embed"'],
            badge_click: [one('sidebar', 'disable'), '"sidebar" opens the reviews in a popup when it is clicked, "disable" makes it not clickable']
        }]
    ];
    // Without a prototype: a code may name any key, "constructor" among them.
    const CODE_OPTS = Object.create(null);
    CODE_GROUPS.forEach(([, layouts, opts]) => Object.keys(opts).forEach(k => {
        const [[test, words], help, own] = opts[k];
        CODE_OPTS[k] = {test, words, help, layouts: (own || layouts).split(' ')};
    }));
    const stored = v => typeof v === 'boolean' ? v : String(v).trim();
    // Core's default of a switch may be empty (min_letter): off and empty are the same choice.
    const same = (v, d) => stored(v) === stored(d == null ? '' : d) || v === false && (d === '' || d == null);
    // A stored value as a code writes it: empty as Plugin_Theme::options takes it on save, older breakpoints without the "px" and spaces the editor reads past.
    const read = (k, v, d) => v === '' ? (k === 'cache' ? '' : k === 'pagination' ? '0' : d) : k === 'slider_breakpoints' ? String(v).replace(/px|\s/gi, '') : v;
    const hex = v => /^#[0-9a-f]{6}$/i.test(v);
    const px = (min, max) => v => /^\d+px$/.test(v) && parseInt(v, 10) >= min && parseInt(v, 10) <= max;
    // The card variables as the card controls can show them (Themes::valid on the server drops any other value), each with the words for the chat.
    const CODE_VARS = {
        '--card-bg': [v => hex(v) || v === 'transparent' || !!gradient(v), '#rrggbb, transparent or linear-gradient(<0 to 360>deg, #rrggbb, #rrggbb)'],
        '--card-br': [v => v === '1px solid' || v === 'none', '1px solid or none'],
        '--card-radius': [px(0, 24), '0px to 24px'],
        '--card-star-size': [px(12, 28), '12px to 28px'],
        '--card-img-size': [px(32, 64), '32px to 64px'],
        '--img-filter': [v => v === 'none' || v === 'grayscale(1)', 'none or grayscale(1)'],
        '--card-text-lines': [v => /^([2-8]|none)$/.test(v), '2 to 8, or none']
    };
    ['--card-br-color', '--card-band-bg', '--card-star-color', '--name-color', '--card-color', '--time-color'].forEach(n => { CODE_VARS[n] = [hex, '#rrggbb']; });
    CODE_VARS['--card-sep-color'] = [v => hex(v) || v === 'currentColor', '#rrggbb or currentColor'];

    // As Themes::css_vars takes a value: an unclosed bracket or comment would swallow every declaration after it.
    const plain = v => {
        let depth = 0;
        for (const c of v) if ((depth += c === '(' ? 1 : c === ')' ? -1 : 0) < 0) return false;
        return !depth && /^[\w\s#%.,()/*+-]+$/.test(v) && !/url\(|expression\(|\/\*|,$/i.test(v);
    };

    // The layouts a key of a code belongs to, or null for a key that is no option: a badge's content is its rating layout.
    const layoutsOf = k => k === 'card_layout' ? CARDS : k === 'rating_layout' ? LAYOUTS : CODE_OPTS[k] ? CODE_OPTS[k].layouts : null;

    // A bar spans an edge; a badge at "top" or "bottom" would lie across the screen as an unseen strip that takes the clicks; a design with badge_pos embed has the page alone.
    const posFits = (pos, o) => o.badge_pos === 'embed' ? pos === 'embed' : !!o.badge_bar || pos !== 'top' && pos !== 'bottom';

    // A bar gives its phrase a width along the rating's row (badge.css); in a column that width would be the bar's height.
    const barForm = layout => {
        let ok = true;
        const walk = n => (n.items || []).forEach(c => { if (c.el === 'phrase' && !c.hidden && n.dir !== 'row') ok = false; walk(c); });
        rpi.Card.parse(layout, 'rating').sections.forEach(walk);
        return ok;
    };

    // Whether the widget's current code shows option k (left out when it is the default): what codeOf hands out, and all a code can replace.
    const inCode = (options, k, d) => {
        const v = stored(read(k, options[k], d));
        return !KEPT.includes(k) && CODE_OPTS[k].layouts.includes(options.view_mode) && CODE_OPTS[k].test(v) && (k !== 'badge_pos' || posFits(v, options));
    };

    // The options every badge holds, at Core's defaults: its pick and its opening put them under it, and its editor reads them as they are.
    const badgeBase = defaults => ({badge_pos: defaults.badge_pos, badge_tone: defaults.badge_tone, badge_click: defaults.badge_click});

    // The theme {opts, vars} in a chat's answer, {errors} in words the chat can act on, or null for a text without a code; a code is for the layout its view_mode names, else for mode.
    function readTheme(answer, shadows, mode) {
        const s = String(answer), starts = [...s.matchAll(/\{\s*"(opts|vars)"/g)].map(m => m.index);
        let code = null;
        // The last code in the text is the chat's latest; an answer pasted whole has braces in the words after the code too.
        for (let i = starts.length - 1; i >= 0 && !code; i--) {
            for (let end = s.lastIndexOf('}'); end > starts[i] && !code; end = s.lastIndexOf('}', end - 1)) {
                try { code = JSON.parse(s.slice(starts[i], end + 1)); } catch (e) {}
            }
        }
        if (!code || typeof code.opts !== 'object' || !code.opts) return null;
        const errors = [], opts = {}, vars = {};
        const layout = LAYOUTS.includes(stored(code.opts.view_mode)) ? stored(code.opts.view_mode) : mode;
        // A badge and the other layouts share the options the table gives to every layout; among the others an option of another layout waits for it, as the editor keeps it.
        const here = k => k === 'card_layout' ? CARDS.includes(layout) : layoutsOf(k).some(l => (l === 'badge') === (layout === 'badge'));
        Object.keys(code.opts).forEach(k => {
            if (!layoutsOf(k)) errors.push(k + ' is not an option of the theme code.');
            else if (!here(k)) errors.push(k + ' is not an option of a ' + layout + ', only of: ' + layoutsOf(k).join(', ') + '. Leave it out.');
        });
        [['card_layout', 'card'], ['rating_layout', 'rating']].forEach(([key, kind]) => {
            if (!here(key)) return;
            if (typeof code.opts[key] !== 'string' || !code.opts[key].trim()) return errors.push(key + ' is missing.');
            try { opts[key] = rpi.Card.serialize(rpi.Card.parse(code.opts[key], kind, true)); } catch (e) { errors.push(key + ': ' + e.message + '.'); }
        });
        Object.keys(CODE_OPTS).forEach(k => {
            if (code.opts[k] === undefined || !here(k)) return;
            const v = stored(code.opts[k]);
            if (!CODE_OPTS[k].test(v)) errors.push(k + ': use ' + CODE_OPTS[k].words + '.');
            else opts[k] = v;
        });
        if (opts.badge_pos && !posFits(opts.badge_pos, opts)) errors.push('badge_pos "' + opts.badge_pos + '" is a bar\'s place: send badge_bar true with it, or use a corner.');
        if (opts.badge_bar === true && opts.rating_layout && !barForm(opts.rating_layout)) errors.push('rating_layout: on a bar (badge_bar true) the phrase stands on the rating\'s line, as in "(stars{logo}+count{dot})+phrase"; a phrase under the rating is a badge\'s form.');
        const given = code.vars && typeof code.vars === 'object' ? code.vars : {};
        Object.keys(given).forEach(n => {
            let v = String(given[n]).replace(/\s*,\s*/g, ', ').trim();
            if (n === '--card-shadow' && Object.keys(shadows).includes(v)) v = shadows[v];
            const rule = n === '--card-shadow' ? [x => Object.values(shadows).includes(x), Object.keys(shadows).join(', ')] : CODE_VARS[n];
            // The bubble's tail follows the card's background by itself (withCard).
            if (n === '--card-tail') return;
            if (!/^--[a-z][a-z0-9-]*$/.test(n)) errors.push(n + ' is not a variable name.');
            else if (!(rule ? rule[0] : plain)(v)) errors.push(n + ': ' + v + ' is not allowed. Use ' + (rule ? rule[1] : 'a plain value: no quotes, no url()') + '.');
            else vars[n] = v;
        });
        return errors.length ? {errors} : {opts, vars};
    }

    // What a picked design, and a code for the other family (a badge, or not), keep of the widget: its values of keys.
    const carried = (o, keys) => keys.reduce((kept, k) => { if (o && o[k] !== undefined) kept[k] = o[k]; return kept; }, {});

    // A code replaces the options of its layout that the current code shows; a badge's base and pagination (a save without it keeps the stored one) lie under as defaults, KEPT stay unless named.
    const KEPT = ['view_mode', 'dark_theme'];
    // The options a badge shares with other layouts: a code for the other family keeps them beside the settings.
    const SHARED = Object.keys(CODE_OPTS).filter(k => !KEPT.includes(k) && CODE_OPTS[k].layouts.includes('badge') && CODE_OPTS[k].layouts.length > 1);
    function applyCode(options, theme, shadows, defaults, settings) {
        const mode = theme.opts.view_mode || options.view_mode, badge = mode === 'badge', own = badge === (options.view_mode === 'badge');
        const o = own ? Object.assign({}, options) : carried(options, settings.concat(SHARED));
        delete o.theme;
        delete o.card_layout;
        if (own) Object.keys(CODE_OPTS).forEach(k => { if (inCode(options, k, defaults[k]) && CODE_OPTS[k].layouts.includes(mode)) delete o[k]; });
        const under = Object.assign(badge ? badgeBase(defaults) : {}, CODE_OPTS.pagination.layouts.includes(mode) ? {pagination: defaults.pagination} : {});
        const sv = text(theme.vars);
        return Object.assign(under, o, theme.opts, {style_vars: CARDS.includes(mode) ? withCard(sv, skinOf(sv, shadows), shadows) : sv});
    }

    // The prompt names the layout and the page in words; in the code a chat would keep them and undo a switch made in the plugin since.
    function codeOf(options, shadows, defaults) {
        const mode = options.view_mode, opts = {};
        if (CARDS.includes(mode)) opts.card_layout = options.card_layout || '';
        opts.rating_layout = options.rating_layout || '';
        Object.keys(CODE_OPTS).forEach(k => {
            const v = read(k, options[k], defaults[k]);
            if (inCode(options, k, defaults[k]) && !same(v, defaults[k])) opts[k] = stored(v);
        });
        const vars = pairs(options.style_vars);
        delete vars['--card-tail'];
        const shadow = Object.keys(shadows).find(k => shadows[k] === vars['--card-shadow']);
        if (shadow) vars['--card-shadow'] = shadow;
        return {opts, vars};
    }

    // The options part of the prompt; a default is Core's as a code writes it, and a kept option has none.
    function codeOptions(defaults) {
        const shown = k => KEPT.includes(k) ? '' : CODE_OPTS[k].test(false) ? String(!!defaults[k]) : defaults[k] === '' || defaults[k] == null ? '' : JSON.stringify(stored(defaults[k]));
        return CODE_GROUPS.map(([group, layouts, opts]) => group + ' (' + layouts.split(' ').join(', ') + '):\n' + Object.keys(opts).map(k => {
            const o = CODE_OPTS[k], d = shown(k);
            return '- ' + k + (o.layouts.join(' ') === layouts ? '' : ' (' + o.layouts.join(', ') + ')') + ': ' + o.help + (d ? ' (' + d + ')' : '') + '.';
        }).join('\n')).join('\n');
    }

    return {LEGACY_KEYS, LIGHT, CARD_VARS, pairs, text, cardVars, cardRead, skinOf, withCard, dark, applyTheme, hasTheme, defaultTheme,
        headerLayout, badgeLayout, wideHeader, standardSkin, convert, isLegacy, attr, has, drop, lead, after, carried, posFits, badgeBase, readTheme, applyCode, codeOf, codeOptions};
})();
