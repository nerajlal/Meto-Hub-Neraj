@php
    $metaPixelId = trim((string) config('marketing.analytics.meta_pixel_id', ''));
@endphp
@if(!empty($metaPixelId) && preg_match('/^[0-9]{5,25}$/', $metaPixelId))
<!-- Meta Pixel Code -->
<script>
!function(f,b,e,v,n,t,s)
{if(f.fbq)return;n=f.fbq=function(){n.callMethod?
n.callMethod.apply(n,arguments):n.queue.push(arguments)};
if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';
n.queue=[];t=b.createElement(e);t.async=!0;
t.src=v;s=b.getElementsByTagName(e)[0];
s.parentNode.insertBefore(t,s)}(window, document,'script',
'https://connect.facebook.net/en_US/fbevents.js');
fbq('init', '{{ $metaPixelId }}');
fbq('track', 'PageView');
window.MetoHubLandingPixel = {
  track: function(eventName, params) {
    if (typeof window.fbq === 'function' && ['Lead', 'CompleteRegistration'].indexOf(eventName) !== -1) {
      window.fbq('track', eventName, params || {});
    }
  }
};
</script>
@endif
