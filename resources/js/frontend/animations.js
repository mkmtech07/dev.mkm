const animationSelector = '.animate-on-scroll, [data-counter-value]';
const animationReadyClass = 'js-animation-ready';
const animationPreparedClass = 'is-reveal-prepared';
const reducedMotionQuery = '(prefers-reduced-motion: reduce)';
const observerOptions = {
    rootMargin: '0px 0px -60px 0px',
    threshold: 0.16,
};
const imageRevealTimeout = 1800;
let intersectionObserver = null;
let mutationObserver = null;
let motionQuery = null;
let refreshFrame = 0;

const prefersReducedMotion = () => Boolean(
    window.matchMedia?.(reducedMotionQuery).matches
);

const markAnimationsReady = () => {
    document.body?.classList.add(animationReadyClass);
};

const revealElement = (element) => {
    element.classList.add('is-visible');
    delete element.dataset.scrollAnimationBound;
    delete element.dataset.scrollAnimationPending;
};

const setStaggerIndex = (element) => {
    if (! element.classList.contains('stagger-item') || element.style.getPropertyValue('--stagger-index')) {
        return;
    }

    const parent = element.closest('.stagger-parent') || element.parentElement;
    const siblings = Array.from(parent?.children || [])
        .filter((child) => child.classList.contains('stagger-item'));
    const index = Math.max(0, siblings.indexOf(element));

    element.style.setProperty('--stagger-index', String(index));
};

const setChildStaggerIndexes = (parent) => {
    if (! parent.classList.contains('stagger-parent')) {
        return;
    }

    Array.from(parent.children)
        .filter((child) => child.classList.contains('stagger-item'))
        .forEach((child, index) => {
            if (! child.style.getPropertyValue('--stagger-index')) {
                child.style.setProperty('--stagger-index', String(index));
            }
        });
};

const prepareElement = (element) => {
    if (element.classList.contains('animate-on-scroll')) {
        element.classList.add(animationPreparedClass);
    }

    setStaggerIndex(element);
    setChildStaggerIndexes(element);
};

const formatCounterValue = (value) => {
    if (! Number.isFinite(value)) {
        return '';
    }

    return new Intl.NumberFormat('en-IN', { maximumFractionDigits: 0 }).format(value);
};

const animateCounter = (element) => {
    if (element.dataset.counterAnimated === 'true') {
        return;
    }

    element.dataset.counterAnimated = 'true';
    const target = Number(element.dataset.counterValue || 0);
    const suffix = element.dataset.counterSuffix || '';

    if (! Number.isFinite(target) || prefersReducedMotion()) {
        element.textContent = `${formatCounterValue(target)}${suffix}`;
        return;
    }

    const duration = 900;
    const startTime = window.performance.now();

    const tick = (now) => {
        const progress = Math.min((now - startTime) / duration, 1);
        const eased = 1 - Math.pow(1 - progress, 3);
        element.textContent = `${formatCounterValue(Math.round(target * eased))}${suffix}`;

        if (progress < 1) {
            window.requestAnimationFrame(tick);
        }
    };

    element.textContent = `0${suffix}`;
    window.requestAnimationFrame(tick);
};

const imagesInElement = (element) => {
    const images = [];

    if (typeof HTMLImageElement !== 'undefined' && element instanceof HTMLImageElement) {
        images.push(element);
    }

    images.push(...Array.from(element.querySelectorAll?.('img') || []));

    return [...new Set(images)].filter((image) => ! image.complete);
};

const waitForImages = (element) => {
    const pendingImages = imagesInElement(element);

    if (! pendingImages.length) {
        return null;
    }

    return new Promise((resolve) => {
        let remaining = pendingImages.length;
        const cleanups = [];
        let settled = false;

        const finish = () => {
            if (settled) {
                return;
            }

            settled = true;
            cleanups.forEach((cleanup) => cleanup());
            resolve();
        };

        const markDone = () => {
            remaining -= 1;

            if (remaining <= 0) {
                finish();
            }
        };

        const timeout = window.setTimeout(finish, imageRevealTimeout);
        cleanups.push(() => window.clearTimeout(timeout));

        pendingImages.forEach((image) => {
            const onDone = () => markDone();

            image.addEventListener('load', onDone, { once: true });
            image.addEventListener('error', onDone, { once: true });
            cleanups.push(() => {
                image.removeEventListener('load', onDone);
                image.removeEventListener('error', onDone);
            });

            if (image.complete) {
                markDone();
            }
        });
    });
};

const finishReveal = (element) => {
    revealElement(element);

    if (element.matches('[data-counter-value]')) {
        animateCounter(element);
    }
};

const revealAndAnimate = (element, { waitForMedia = true } = {}) => {
    if (element.dataset.scrollAnimationPending === 'true') {
        return;
    }

    prepareElement(element);

    if (! waitForMedia || prefersReducedMotion()) {
        finishReveal(element);
        return;
    }

    const imageWait = waitForImages(element);

    if (! imageWait) {
        finishReveal(element);
        return;
    }

    element.dataset.scrollAnimationPending = 'true';
    imageWait.then(() => finishReveal(element));
};

const isInRevealRange = (element) => {
    const rect = element.getBoundingClientRect();
    const viewportHeight = window.innerHeight || document.documentElement.clientHeight;

    return rect.top < viewportHeight - 60 && rect.bottom > 0;
};

const handleIntersect = (entries) => {
    entries.forEach((entry) => {
        if (! entry.isIntersecting) {
            return;
        }

        revealAndAnimate(entry.target);
        intersectionObserver?.unobserve(entry.target);
    });
};

const ensureObserver = () => {
    if (intersectionObserver || prefersReducedMotion()) {
        return;
    }

    intersectionObserver = new IntersectionObserver(handleIntersect, {
        ...observerOptions,
    });
};

const animationElements = () => Array.from(document.querySelectorAll(animationSelector));

const revealAllWithoutMotion = (elements) => {
    intersectionObserver?.disconnect();
    intersectionObserver = null;
    elements.forEach((element) => revealAndAnimate(element, { waitForMedia: false }));
};

export const refreshScrollAnimations = () => {
    if (typeof window === 'undefined' || typeof document === 'undefined') {
        return;
    }

    if (refreshFrame) {
        window.cancelAnimationFrame(refreshFrame);
    }

    refreshFrame = window.requestAnimationFrame(() => {
        refreshFrame = 0;
        const elements = animationElements();

        markAnimationsReady();

        if (prefersReducedMotion()) {
            revealAllWithoutMotion(elements);
            return;
        }

        ensureObserver();
        elements
            .filter((element) => (
                element.dataset.scrollAnimationBound !== 'true'
                && element.dataset.scrollAnimationPending !== 'true'
                && ! element.classList.contains('is-visible')
            ))
            .forEach((element) => {
                prepareElement(element);

                if (isInRevealRange(element)) {
                    revealAndAnimate(element);
                    return;
                }

                element.dataset.scrollAnimationBound = 'true';
                intersectionObserver?.observe(element);
            });
    });
};

export const startScrollAnimations = () => {
    if (typeof window === 'undefined' || typeof document === 'undefined') {
        return;
    }

    motionQuery = window.matchMedia?.(reducedMotionQuery) || null;

    if (motionQuery?.addEventListener) {
        motionQuery.addEventListener('change', refreshScrollAnimations);
    } else {
        motionQuery?.addListener?.(refreshScrollAnimations);
    }

    mutationObserver?.disconnect();
    mutationObserver = new MutationObserver(refreshScrollAnimations);
    mutationObserver.observe(document.body, { childList: true, subtree: true });

    refreshScrollAnimations();
};