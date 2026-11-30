import { startStimulusApp } from '@symfony/stimulus-bridge';
import * as Turbo from '@hotwired/turbo';

document.addEventListener('turbo:visit', () => {
    Turbo.cache.clear();
});

const app = startStimulusApp(require.context(
    '@symfony/stimulus-bridge/lazy-controller-loader!./controllers',
    true,
    /\.[jt]sx?$/
));