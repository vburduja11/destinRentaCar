{{-- Spec §4.1: AutoRental structured data, built from Business details and hours. --}}
<script type="application/ld+json">{!! json_encode(app(\App\Domain\Site\BusinessSchema::class)->autoRental(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
