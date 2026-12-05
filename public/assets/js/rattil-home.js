(function () {
        // تلاوة موزونة: تُضاء الكلمات واحدة تلو الأخرى
        var v = document.getElementById('rt-verse');
        var w = [].slice.call(v.querySelectorAll('.w'));
        var fill = document.getElementById('rt-fill');
        var i = -1, timer;
        function set(n) {
            w.forEach(function (el, k) { el.classList.toggle('done', k < n); el.classList.toggle('on', k === n); });
            fill.style.transform = 'scaleX(' + ((n + 1) / w.length) + ')';
        }
        function tick() {
            i++;
            if (i >= w.length) {
                w.forEach(function (el) { el.classList.remove('on'); el.classList.add('done'); });
                timer = setTimeout(function () {
                    i = -1;
                    w.forEach(function (el) { el.classList.remove('done'); });
                    fill.style.transform = 'scaleX(0)';
                    timer = setTimeout(tick, 800);
                }, 2600);
                return;
            }
            set(i);
            timer = setTimeout(tick, 850);
        }
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            w.forEach(function (el) { el.classList.add('done'); });
            fill.style.transform = 'scaleX(1)';
        } else {
            w.forEach(function (el, k) {
                el.addEventListener('click', function () { clearTimeout(timer); i = k; set(k); timer = setTimeout(tick, 1300); });
            });
            tick();
        }

        // ---------- تأثيرات الماوس والحركة ----------
        var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var fine = window.matchMedia('(hover: hover) and (pointer: fine)').matches;
        var root = document.querySelector('.rt2');
        if (reduce) return;

        // ظهور تدريجي عند التمرير
        // إطار ثابت: المشاهد تتبدّل داخل الإطار مع التمرير (على الشاشات الكبيرة فقط)
        // Keep the page in normal document flow at every viewport size.
        // The former pinned-scene mode caused jumps and full reloads on resize.
        var pinned = false;
        if (pinned) {
            root.classList.add('rt-pinned');
            var stage = document.getElementById('rt-stage');
            var scenes = [].slice.call(root.querySelectorAll('.rt-hero, .rt-roles-sec, .rt-steps-sec'));
            var dots = [].slice.call(root.querySelectorAll('.rt-dots button'));
            scenes.forEach(function (sc) {
                sc.classList.add('rt-scene');
                var kids = sc.classList.contains('rt-hero')
                    ? [].slice.call(sc.querySelectorAll('.rt-hero-copy, .rt-mushaf'))
                    : [].slice.call(sc.querySelectorAll('.rt-sec-head, .rt-role, .rt-step'));
                kids.forEach(function (el, k) { el.setAttribute('data-k', ''); el.style.setProperty('--k', k); });
            });
            var range = function () { return Math.max(1, stage.offsetHeight - window.innerHeight); };
            var progress = function () { return Math.min(1, Math.max(0, -stage.getBoundingClientRect().top / range())); };
            var update = function () {
                var t = progress() * 3;
                scenes.forEach(function (sc, i) {
                    var d = t - (i + .5);
                    if (i === 0 && d < 0) d = 0;
                    if (i === scenes.length - 1 && d > 0) d = 0;
                    var o = Math.min(1, Math.max(0, 1 - (Math.abs(d) - .3) / .22));
                    sc.style.setProperty('--o', o.toFixed(3));
                    sc.style.setProperty('--y', (-d * 34).toFixed(2) + 'vh');
                    sc.style.visibility = o <= .01 ? 'hidden' : 'visible';
                    sc.style.pointerEvents = o > .6 ? 'auto' : 'none';
                });
                var act = Math.min(scenes.length - 1, Math.floor(t));
                dots.forEach(function (b, k) { b.classList.toggle('on', k === act); });
                var sl = root.querySelector('.rt-steps'); if (sl) sl.classList.toggle('in', t > 2.15);
            };
            var ticking = false;
            window.addEventListener('scroll', function () {
                if (ticking) return; ticking = true;
                requestAnimationFrame(function () { ticking = false; update(); });
            }, { passive: true });
            window.addEventListener('resize', update);
            update();

            var goTo = function (i) {
                var frac = i === 0 ? 0 : (i === scenes.length - 1 ? 1 : (i + .5) / 3);
                var top = stage.getBoundingClientRect().top + window.scrollY + range() * frac;
                window.scrollTo({ top: top, behavior: 'smooth' });
            };
            dots.forEach(function (b, k) { b.addEventListener('click', function () { goTo(k); }); });
            [].forEach.call(root.querySelectorAll('a[href="#about"]'), function (a) {
                a.addEventListener('click', function (e) { e.preventDefault(); goTo(1); });
            });
        }

        root.classList.add('rt-js');
        var items = pinned ? [] : [].slice.call(root.querySelectorAll('.rt-sec-head, .rt-role, .rt-step, .rt-close .rt-wrap'));
        items.forEach(function (el) {
            el.setAttribute('data-reveal', '');
            var sibs = [].slice.call(el.parentNode.children).filter(function (n) { return n.hasAttribute('data-reveal') || n === el; });
            el.style.setProperty('--d', (sibs.indexOf(el) * 0.12) + 's');
        });
        if ('IntersectionObserver' in window) {
            var io = new IntersectionObserver(function (es) {
                es.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target); } });
            }, { threshold: .15 });
            items.forEach(function (el) { io.observe(el); });
        } else { items.forEach(function (el) { el.classList.add('in'); }); }

        if (!pinned) {
            var sl2 = root.querySelector('.rt-steps');
            if ('IntersectionObserver' in window) {
                var so = new IntersectionObserver(function (es) { es.forEach(function (e) { if (e.isIntersecting) { sl2.classList.add('in'); so.disconnect(); } }); }, { threshold: .4 });
                so.observe(sl2);
            } else { sl2.classList.add('in'); }
        }

        if (!fine) return;

        // توهّج البطل + ميلان بطاقة المصحف
        var hero = root.querySelector('.rt-hero');
        var card = root.querySelector('.rt-mushaf');
        hero.addEventListener('mousemove', function (e) {
            var r = hero.getBoundingClientRect();
            hero.style.setProperty('--mx', (e.clientX - r.left) + 'px');
            hero.style.setProperty('--my', (e.clientY - r.top) + 'px');
            hero.classList.add('is-live');
        });
        hero.addEventListener('mouseleave', function () { hero.classList.remove('is-live'); });
        card.addEventListener('mousemove', function (e) {
            var r = card.getBoundingClientRect();
            var px = (e.clientX - r.left) / r.width, py = (e.clientY - r.top) / r.height;
            card.style.setProperty('--ry', ((px - .5) * 8) + 'deg');
            card.style.setProperty('--rx', ((.5 - py) * 8) + 'deg');
            card.style.setProperty('--gx', (px * 100) + '%');
            card.style.setProperty('--gy', (py * 100) + '%');
            card.classList.add('is-tilt');
        });
        card.addEventListener('mouseleave', function () {
            card.classList.remove('is-tilt');
            card.style.setProperty('--rx', '0deg'); card.style.setProperty('--ry', '0deg');
        });

        // إضاءة بطاقات الأدوار تتبع المؤشر
        [].forEach.call(root.querySelectorAll('.rt-role'), function (c) {
            c.addEventListener('mousemove', function (e) {
                var r = c.getBoundingClientRect();
                c.style.setProperty('--x', (e.clientX - r.left) + 'px');
                c.style.setProperty('--y', (e.clientY - r.top) + 'px');
            });
        });

        // أزرار تنجذب نحو المؤشر
        [].forEach.call(root.querySelectorAll('.rt-btn'), function (b) {
            b.addEventListener('mousemove', function (e) {
                var r = b.getBoundingClientRect();
                b.style.setProperty('--tx', ((e.clientX - r.left - r.width / 2) * .18) + 'px');
                b.style.setProperty('--ty', ((e.clientY - r.top - r.height / 2) * .28) + 'px');
            });
            b.addEventListener('mouseleave', function () { b.style.setProperty('--tx', '0px'); b.style.setProperty('--ty', '0px'); });
        });
    })();
