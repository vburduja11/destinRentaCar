<?php

/*
| Every rule gets a test that changes the setting and checks the effect
| (spec section 12). Rule 1 is in tests/Feature/Drivers/MinimumAgeTest.php.
| The rest need the code that uses them; each todo names the phase.
*/

it('rule 2: a young-driver fee is added for drivers under 25')->todo('Phase 4: pricing');
it('rule 3: the insurance wording shows on the agreement')->todo('Phase 8: agreements (review step: tests/Feature/Booking/BookingFlowTest.php)');
it('rule 4: the deposit amount is the hold placed at pickup')->todo('Phase 10: deposits');
it('rule 5: the hold is placed at the chosen time')->todo('Phase 10: deposits');
it('rule 6: long rentals follow the chosen hold plan')->todo('Phase 10: deposits');
it('rule 7: the hold is released after the set hours')->todo('Phase 10: deposits');
it('rule 8: extra miles over the allowance are charged')->todo('Phase 9: inspections');
it('rule 9: a lower fuel level adds the refuel charge')->todo('Phase 9: inspections');
it('rule 10: cancelling shows and refunds the policy amount')->todo('Phase 11: manage booking');
it('rule 11: returns after the grace period add the late fee')->todo('Phase 9: inspections');
it('rule 12: the cleaning fee can be added on return')->todo('Phase 9: inspections');
it('rule 13: prohibited uses print on the agreement')->todo('Phase 8: agreements');
it('rule 14: extras are priced with the chosen model')->todo('Phase 4: pricing');
it('rule 15: only enabled places can be chosen and fees apply')->todo('Phase 4: pricing');
it('rule 16: pickups outside hours are refused or charged')->todo('Phase 4: availability');
it('rule 17: trips shorter or longer than allowed are refused')->todo('Phase 4: availability');
it('rule 18: the turnaround buffer blocks back-to-back bookings')->todo('Phase 4: availability');
it('rule 19: only the enabled payment methods are offered; cash only when on')->todo('Phase 6: Stripe');
it('rule 20: additional drivers are charged and limited')->todo('Phase 4: pricing');
it('rule 21: license photos are deleted after the set days')->todo('Phase 7: drivers');
it('rule 22: the approval checklist uses the chosen checks and roles')->todo('Phase 7: drivers');
it('rule 23: unapproved drivers follow the chosen pickup rule')->todo('Phase 7: drivers');
it('rule 24: a rejected driver triggers the chosen refund')->todo('Phase 7: drivers');
it('rule 25: online signing appears only when allowed')->todo('Phase 8: agreements');
it('rule 26: no text messages are sent while SMS is off')->todo('Phase 13: emails');
it('rule 27: tax and surcharges are added to the quote')->todo('Phase 4: pricing');
