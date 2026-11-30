export function outsideClick(element, callback) {
    function listener(e) {
        if (!element.contains(e.target)) callback(e);
    }

    document.addEventListener('click', listener);

    return () => document.removeEventListener('click', listener);
}