<?php
/**
 * Manage My Booking lookup: PNR + lead passenger last name.
 *
 * @var string $pnr
 */
?>
<section class="page-head page-head-compact">
  <div class="container">
    <h1>Manage my booking</h1>
    <p>Retrieve your trip to view your itinerary, change a flight, cancel, check in online or download boarding passes.</p>
  </div>
</section>

<section class="page-body">
  <div class="container" style="max-width:980px;">
    <div class="detail-grid" style="grid-template-columns: minmax(0, 1.1fr) minmax(0, .9fr);">
      <div class="card card-accent">
        <div class="card-head">
          <h2>Find your trip</h2>
          <span class="badge badge-gold">Secure lookup</span>
        </div>
        <div class="card-body">
          <form method="post" action="<?= e(url('/manage/lookup')) ?>" novalidate>
            <?= csrf_field() ?>
            <div class="field">
              <label for="lookup-pnr">Booking reference (PNR)</label>
              <input type="text" id="lookup-pnr" name="pnr" value="<?= e($pnr) ?>" required minlength="6" maxlength="6" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="e.g. K7M2QX" style="text-transform:uppercase;letter-spacing:.14em;font-weight:750;" aria-describedby="lookup-pnr-hint">
              <div class="field-hint" id="lookup-pnr-hint">The 6-character code in your confirmation email (letters and numbers).</div>
            </div>
            <div class="field">
              <label for="lookup-last">Lead passenger’s last name</label>
              <input type="text" id="lookup-last" name="last_name" required maxlength="60" autocomplete="family-name" placeholder="As shown on the booking">
              <div class="field-hint">We use this to make sure only you can view or change the booking.</div>
            </div>
            <button type="submit" class="btn btn-primary btn-lg btn-block">Retrieve my booking →</button>
          </form>

          <hr>

          <h3 style="font-size:1rem;">What you can do online</h3>
          <ul class="small muted" style="margin:0;padding-left:1.1rem;">
            <li>View your full itinerary, e-ticket numbers and seat assignments.</li>
            <li>Change to an earlier or later flight on the same route (fees may apply).</li>
            <li>Cancel with an instant, jurisdiction-aware refund or voucher quote.</li>
            <li>Check in from 48 hours before departure and print boarding passes.</li>
          </ul>
        </div>
        <div class="card-foot small muted">
          Booked as a guest? No problem — your PNR and last name are all you need. Signed-in members can also open their trips from <a href="<?= e(url('/account')) ?>">My account</a>.
        </div>
      </div>

      <div class="grid" style="gap:1rem;">
        <div class="card card-pad">
          <div class="uppercase muted">Check-in window</div>
          <h3 class="mb-1">Online check-in opens 48 hours before departure</h3>
          <p class="small muted mb-2">Check in after retrieving your booking, confirm your travel document details (APIS) and get a mobile boarding pass with barcode. Check-in closes 60 minutes before departure.</p>
          <a class="btn btn-outline btn-block" href="<?= e(url('/flight-status')) ?>">Check flight status</a>
        </div>
        <div class="card card-pad">
          <div class="uppercase muted">Need a hand?</div>
          <h3 class="mb-1">We’re here 24/7</h3>
          <p class="small muted mb-2">For name corrections, special assistance or multi-airline trips, contact our support team with your PNR.</p>
          <a class="btn btn-ghost btn-block" href="mailto:<?= e((string) config('app.support_email', 'support@orbitalairlines.test')) ?>"><?= e((string) config('app.support_email', 'support@orbitalairlines.test')) ?></a>
        </div>
      </div>
    </div>
  </div>
</section>
