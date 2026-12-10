{{-- Homepage hero: copy left, product demo video right. --}}
<section class="bg-white border-b border-gray-100" aria-labelledby="hero-heading">
    <div class="hp-wrap pt-10 pb-12 lg:pt-14 lg:pb-16">
        <div class="grid lg:grid-cols-[48fr_52fr] gap-10 lg:gap-12 items-center">

            <!-- Copy -->
            <div class="text-center lg:text-left">
                <a href="#ai-tools" class="inline-flex items-center gap-2 h-8 px-3.5 rounded-full bg-[#FAFAFA] border border-[#FED7AA] text-[12.5px] font-medium text-[#111111] hover:border-[#F97316] transition-colors mb-5">
                    <i class="fas fa-wand-magic-sparkles text-[#F97316] text-[11px]" aria-hidden="true"></i>
                    {{ !empty($aiSoon) ? 'Coming soon: AI that writes your outreach emails' : 'AI now writes your outreach emails' }}
                </a>

                <h1 id="hero-heading" class="text-[36px] sm:text-[46px] xl:text-[54px] font-extrabold text-[#111111] leading-[1.08] tracking-[-0.025em] mb-5">
                    Build a Direct Client<br class="hidden sm:block"> Funnel Using<br>
                    <span class="hp-mark">Google Maps</span>
                </h1>

                <p class="hp-lead !text-[15.5px] max-w-[520px] mx-auto lg:mx-0 mb-7">
                    @if(!empty($aiSoon))
                        Find verified businesses on Google Maps, save and organise them, and reach out from your own inbox to
                        <strong class="font-semibold text-[#111111]">turn leads into paying clients.</strong>
                        AI research and personal email drafts are coming soon.
                    @else
                        Find verified businesses on Google Maps, let AI study each one, write a personal email in your voice, and help you
                        <strong class="font-semibold text-[#111111]">turn leads into paying clients.</strong>
                    @endif
                </p>

                <div class="flex flex-col sm:flex-row gap-3 justify-center lg:justify-start mb-5">
                    <a href="{{ route('auth.show') }}#signup" class="hp-btn">Get Started Now <i class="fas fa-arrow-right text-xs" aria-hidden="true"></i></a>
                    <a href="#hp-video" class="hp-btn-ghost">
                        <span class="w-6 h-6 rounded-full bg-[#F97316] text-white flex items-center justify-center"><i class="fas fa-play text-[9px] ml-px" aria-hidden="true"></i></span>
                        Watch Demo
                    </a>
                </div>

                <ul class="flex flex-wrap justify-center lg:justify-start gap-x-6 gap-y-1.5 text-[13px] text-gray-600">
                    <li class="inline-flex items-center gap-1.5"><i class="fas fa-circle-check text-[#F97316]" aria-hidden="true"></i>No credit card required</li>
                    <li class="inline-flex items-center gap-1.5"><i class="fas fa-circle-check text-[#F97316]" aria-hidden="true"></i>3-Day free trial</li>
                </ul>
            </div>

            <!-- Product demo video, playing right in the hero -->
            <div id="hp-video" class="w-full max-w-[640px] mx-auto scroll-mt-24">
                <div class="relative rounded-2xl overflow-hidden bg-black aspect-video border-[1.5px] border-[#111111] shadow-[0_18px_40px_-18px_rgba(17,17,17,.35)]">
                    <iframe class="absolute inset-0 w-full h-full" title="{{ \App\Models\Setting::get('site_name', 'CustomerNearme') }} product demo"
                            src="https://www.youtube.com/embed/PuvIv2q_TdI?rel=0&modestbranding=1"
                            allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                            referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
                </div>
            </div>
        </div>
    </div>
</section>
