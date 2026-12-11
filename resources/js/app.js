import { Livewire, Alpine } from '../../vendor/livewire/livewire/dist/livewire.esm';
import.meta.glob(['../fonts/**'], { eager: false, query: '?url' });
import intersect from '@alpinejs/intersect';
import registerMotion from './site/motion';
import registerSearch from './site/search';
import registerBooking from './site/booking';
import registerFieldChecks from './site/field-checks';
import registerPayment from './site/payment';
import registerChangeAuth from './site/change-auth';
import registerErrorPages from './site/errors';
import registerAnalytics from './site/analytics';
import signaturePad from './signature-pad';

// Website pages use Livewire's bundled Alpine (booking steps are Livewire), so there is one Alpine.
// Filament admin pages load their own scripts and never this file.
Alpine.plugin(intersect);
registerMotion(Alpine);
registerSearch(Alpine);
registerBooking(Alpine, Livewire);
registerFieldChecks(Alpine, Livewire);
registerPayment(Alpine);
registerChangeAuth(Alpine);
registerErrorPages(Alpine);
registerAnalytics(Alpine);
Alpine.data('signaturePad', signaturePad);
Livewire.start();
