{{--
    Floating WhatsApp chat button (Settings > General). Bottom right; on phones it sits above the
    sticky Call / Quote bar. data-call-location feeds the GA4 whatsapp_click event.
--}}
@if (\App\Support\Contact::whatsappButton())
    <a
        href="{{ \App\Support\Contact::whatsappHref() }}"
        target="_blank"
        rel="noopener"
        aria-label="Chat with us on WhatsApp"
        title="Chat with us on WhatsApp"
        data-call-location="whatsapp_float"
        class="fixed right-4 bottom-[calc(5rem+env(safe-area-inset-bottom))] z-40 flex size-14 items-center justify-center rounded-full bg-[#25D366] text-white shadow-lg shadow-black/20 ring-4 ring-white/70 transition duration-200 hover:bg-[#1EBE5A] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#25D366] motion-safe:hover:-translate-y-0.5 md:right-6 md:bottom-6"
    >
        <x-site.whatsapp-icon class="size-7" />
    </a>
@endif
