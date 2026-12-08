<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>DisNaija · Privacy policy</title>
  <!-- Tailwind via CDN -->
  <script src="https://cdn.tailwindcss.com"></script>
  <!-- Inter font & Font Awesome icons (for subtle extras) -->
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
  <style>
    body { font-family: 'Inter', sans-serif; }
    /* smooth scroll & anchor offset */
    html { scroll-behavior: smooth; }
    .anchor-offset::before {
      content: '';
      display: block;
      height: 80px;
      margin-top: -80px;
      visibility: hidden;
      pointer-events: none;
    }
  </style>
</head>
<body class="bg-white text-gray-800 antialiased">

  <!-- navigation – exactly as in the original design (sticky) -->
  <nav class="bg-white shadow-sm sticky top-0 z-10">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4 flex justify-between items-center">
      <div class="text-2xl font-bold text-blue-600">DisNaija App</div>
      <div class="space-x-6 hidden md:block">
        <a href="#" class="hover:text-blue-600">How it works</a>
        <a href="#" class="hover:text-blue-600">For Business</a>
        <a href="#" class="hover:text-blue-600">For Guests</a>
      </div>
      <div class="space-x-3">
        <a href="#" class="text-blue-600 font-medium">Log in</a>
        <a href="#" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 transition">Sign up</a>
      </div>
    </div>
  </nav>

  <!-- HERO simplified for privacy policy (keeps gradient & lock icon) -->
  <section class="bg-gradient-to-br from-blue-50 to-indigo-100 py-16">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col md:flex-row items-center justify-between">
      <div class="md:w-2/3 mb-6 md:mb-0">
        <div class="flex items-center gap-3 text-blue-700 font-semibold text-lg mb-2">
          <i class="fas fa-shield-alt text-2xl"></i>
          <span>Last updated: March 11, 2026</span>
        </div>
        <h1 class="text-4xl md:text-5xl font-bold leading-tight mb-4">Privacy & trust<br>at Dis Naija</h1>
        <p class="text-xl text-gray-600 max-w-2xl">We are committed to protecting your information and being transparent about how we handle hotel, agent, and location data.</p>
      </div>
      <div class="md:w-1/3 flex justify-center">
        <!-- simple illustration – replaces the original hero image -->
        <div class="bg-white/70 backdrop-blur-sm rounded-full p-8 shadow-xl">
          <i class="fas fa-lock text-blue-600 text-7xl"></i>
        </div>
      </div>
    </div>
  </section>

  <!-- MAIN CONTENT: privacy policy with toc + sections -->
  <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12">

    <!-- table of contents card (similar style to the design's feature cards) -->
    <div class="bg-gray-50 p-6 md:p-8 rounded-2xl shadow-sm border border-gray-200 mb-12">
      <h2 class="text-2xl font-semibold flex items-center gap-2 mb-5"><i class="fas fa-list-ul text-blue-600"></i> Quick navigation</h2>
      <div class="flex flex-wrap gap-2" id="toc-container">
        <!-- js will fill this with links to each section -->
      </div>
    </div>

    <!-- privacy policy content – exactly the provided text, enhanced with tailwind classes -->
    <div class="prose prose-lg max-w-none text-gray-700" id="privacy-content">
      <!-- overall intro (no heading) -->
      <p class="text-lg"><span class="font-semibold text-blue-600">Dis Naija</span> is committed to protecting the privacy and security of all users. This Privacy Policy explains how we collect, use, and safeguard information when you use the Dis Naija mobile application and website.</p>

      <!-- each section uses an anchor and consistent styling -->
      <section id="sec1" class="anchor-offset mt-12 scroll-mt-20">
        <h2 class="text-3xl font-bold text-gray-800 border-b-2 border-blue-200 pb-2 mb-5">1. Information We Collect</h2>
        <h3 class="text-xl font-semibold text-blue-700 mt-6 mb-2">📌 Personal Information</h3>
        <p>When agents or administrators create an account, we may collect:</p>
        <ul class="list-disc pl-6 space-y-1 my-3">
          <li>Full name</li><li>Email address</li><li>Phone number</li><li>Organization or agency details</li>
        </ul>

        <h3 class="text-xl font-semibold text-blue-700 mt-6 mb-2">🏨 Hotel Information</h3>
        <p>Field agents may collect hotel-related information including:</p>
        <ul class="list-disc pl-6 space-y-1 my-3">
          <li>Hotel name</li><li>Hotel facilities and services</li><li>Room types and capacity</li>
          <li>Cleanliness and service ratings</li><li>Photos of hotel premises</li><li>Hotel owner contact details</li>
        </ul>

        <h3 class="text-xl font-semibold text-blue-700 mt-6 mb-2">📍 Location Information</h3>
        <p>The app uses GPS technology to capture location data including:</p>
        <ul class="list-disc pl-6 space-y-1 my-3">
          <li>Latitude and longitude</li><li>Street address</li><li>City and state</li>
        </ul>
        <p>This information ensures accurate identification and mapping of hotel locations.</p>

        <h3 class="text-xl font-semibold text-blue-700 mt-6 mb-2">📱 Device Information</h3>
        <p>We may also collect limited technical information such as:</p>
        <ul class="list-disc pl-6 space-y-1 my-3">
          <li>Device type</li><li>Operating system version</li><li>App usage statistics</li><li>Network connection details</li>
        </ul>
        <p>This helps us improve system performance and maintain security.</p>
      </section>

      <section id="sec2" class="anchor-offset mt-16 scroll-mt-20">
        <h2 class="text-3xl font-bold text-gray-800 border-b-2 border-blue-200 pb-2 mb-5">2. How We Use Your Information</h2>
        <p>The information collected may be used to:</p>
        <ul class="list-disc pl-6 space-y-1 my-3">
          <li>Collect and manage hotel classification records</li><li>Automatically generate hotel star ratings</li>
          <li>Provide hotel information to users</li><li>Improve hospitality data accuracy</li>
          <li>Monitor agent submissions</li><li>Generate reports and analytics</li>
          <li>Improve application functionality and security</li>
        </ul>
      </section>

      <section id="sec3" class="anchor-offset mt-16 scroll-mt-20">
        <h2 class="text-3xl font-bold text-gray-800 border-b-2 border-blue-200 pb-2 mb-5">3. Data Security</h2>
        <p>Dis Naija implements appropriate technical and administrative security measures, including:</p>
        <ul class="list-disc pl-6 space-y-1 my-3">
          <li>Encrypted data transmission</li><li>Secure API communication</li>
          <li>Role-based access control for agents and administrators</li><li>Secure storage of uploaded images and records</li>
        </ul>
        <p>While we strive to protect your information, no digital platform can guarantee complete security.</p>
      </section>

      <section id="sec4" class="anchor-offset mt-16 scroll-mt-20">
        <h2 class="text-3xl font-bold text-gray-800 border-b-2 border-blue-200 pb-2 mb-5">4. Sharing of Information</h2>
        <p>We do not sell or rent personal information. Information may only be shared with:</p>
        <ul class="list-disc pl-6 space-y-1 my-3">
          <li>Authorized administrators managing hotel classification</li>
          <li>Government or regulatory tourism authorities where required</li>
          <li>Legal authorities when required by law</li>
        </ul>
      </section>

      <section id="sec5" class="anchor-offset mt-16 scroll-mt-20">
        <h2 class="text-3xl font-bold text-gray-800 border-b-2 border-blue-200 pb-2 mb-5">5. Location Data Usage</h2>
        <p>Location information is collected only for the purpose of:</p>
        <ul class="list-disc pl-6 space-y-1 my-3">
          <li>Identifying hotel locations</li><li>Mapping hotels for users</li><li>Ensuring accurate hotel records</li>
        </ul>
        <p>Location data is captured when agents submit hotel data through the application.</p>
      </section>

      <section id="sec6" class="anchor-offset mt-16 scroll-mt-20">
        <h2 class="text-3xl font-bold text-gray-800 border-b-2 border-blue-200 pb-2 mb-5">6. Data Retention</h2>
        <p>We retain information only as long as necessary to operate the platform, maintain hotel classification records, and comply with applicable laws.</p>
      </section>

      <section id="sec7" class="anchor-offset mt-16 scroll-mt-20">
        <h2 class="text-3xl font-bold text-gray-800 border-b-2 border-blue-200 pb-2 mb-5">7. User Rights</h2>
        <p>Users may request to:</p>
        <ul class="list-disc pl-6 space-y-1 my-3">
          <li>Update their account information</li><li>Correct inaccurate data</li>
          <li>Request removal of personal information where applicable</li>
        </ul>
        <p>Requests can be made through the application administrator.</p>
      </section>

      <section id="sec8" class="anchor-offset mt-16 scroll-mt-20">
        <h2 class="text-3xl font-bold text-gray-800 border-b-2 border-blue-200 pb-2 mb-5">8. Children's Privacy</h2>
        <p>Dis Naija is not intended for individuals under the age of 18, and we do not knowingly collect personal information from children.</p>
      </section>

      <section id="sec9" class="anchor-offset mt-16 scroll-mt-20">
        <h2 class="text-3xl font-bold text-gray-800 border-b-2 border-blue-200 pb-2 mb-5">9. Changes to This Privacy Policy</h2>
        <p>We may update this Privacy Policy periodically. Updates will be published within the app or on the official website.</p>
      </section>

      <section id="sec10" class="anchor-offset mt-16 scroll-mt-20">
        <h2 class="text-3xl font-bold text-gray-800 border-b-2 border-blue-200 pb-2 mb-5">10. Contact Us</h2>
        <div class="bg-blue-50 p-6 rounded-xl border-l-4 border-blue-600 mt-4">
          <p class="font-semibold text-blue-800">📧 Dis Naija Support Team</p>
          <p class="mt-1">Email: <a href="mailto:support@dis-naija.com" class="text-blue-700 underline hover:text-blue-900">support@dis-naija.com</a></p>
          <p>Website: <a href="https://www.dis-naija.com" target="_blank" class="text-blue-700 underline hover:text-blue-900">www.dis-naija.com</a></p>
          <p class="mt-3 text-gray-700">For questions or concerns about this Privacy Policy, please contact us anytime.</p>
        </div>
      </section>
    </div>
  </div>

  <!-- FOOTER exactly as in the original (with partner placeholders) -->
  <footer class="bg-gray-800 text-gray-300 py-12 mt-16">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
      <!-- partnership logos (same placeholders) -->
      <div class="mb-8 text-center">
        <h3 class="text-sm uppercase tracking-wider text-gray-400 mb-4">Our Partners</h3>
        <div class="flex flex-wrap justify-center items-center gap-8">
          <div class="bg-gray-700 w-24 h-12 rounded flex items-center justify-center text-gray-300 text-xs">Partner 1</div>
          <div class="bg-gray-700 w-24 h-12 rounded flex items-center justify-center text-gray-300 text-xs">Partner 2</div>
          <div class="bg-gray-700 w-24 h-12 rounded flex items-center justify-center text-gray-300 text-xs">Partner 3</div>
          <div class="bg-gray-700 w-24 h-12 rounded flex items-center justify-center text-gray-300 text-xs">Partner 4</div>
          <div class="bg-gray-700 w-24 h-12 rounded flex items-center justify-center text-gray-300 text-xs">Partner 5</div>
        </div>
        <p class="text-xs text-gray-500 mt-2">Replace these placeholders with your actual partner logos.</p>
      </div>
      
      <div class="border-t border-gray-700 pt-8 text-center text-sm">
        &copy; 2025 DisNaija App. All rights reserved. Powered By <a href="https://edrictech.com.ng" target="_blank" class="text-blue-400 hover:underline">EdricTech</a> | 
        <a href="#" class="text-blue-400 hover:underline">Privacy Policy</a> | 
        <a href="#" class="text-blue-400 hover:underline">Terms of Service</a>
      </div>
    </div>
  </footer>

  <!-- simple back‑to‑top button (optional, kept subtle) -->
  <button id="backToTop" class="fixed bottom-6 right-6 bg-blue-600 text-white w-12 h-12 rounded-full shadow-lg flex items-center justify-center hover:bg-blue-700 transition opacity-0 invisible pointer-events-none">
    <i class="fas fa-arrow-up"></i>
  </button>

  <script>
    (function() {
      // build table of contents from h2 elements (inside #privacy-content)
      const tocContainer = document.getElementById('toc-container');
      const sections = document.querySelectorAll('#privacy-content section[id]');
      
      if (tocContainer && sections.length) {
        sections.forEach(section => {
          const h2 = section.querySelector('h2');
          if (!h2) return;
          const id = section.getAttribute('id');
          const text = h2.textContent.trim(); // e.g. "1. Information We Collect"
          
          const link = document.createElement('a');
          link.href = `#${id}`;
          link.className = 'bg-blue-100 text-blue-800 hover:bg-blue-200 px-4 py-2 rounded-full text-sm font-medium transition border border-blue-300 shadow-sm';
          link.innerHTML = `<i class="fas fa-chevron-right mr-1 text-xs"></i>${text}`;
          
          // smooth scroll
          link.addEventListener('click', (e) => {
            e.preventDefault();
            const target = document.getElementById(id);
            if (target) {
              target.scrollIntoView({ behavior: 'smooth', block: 'start' });
              history.pushState(null, null, `#${id}`);
            }
          });
          
          tocContainer.appendChild(link);
        });
      }

      // back to top visibility
      const backBtn = document.getElementById('backToTop');
      window.addEventListener('scroll', () => {
        if (window.scrollY > 500) {
          backBtn.classList.remove('opacity-0', 'invisible', 'pointer-events-none');
          backBtn.classList.add('opacity-100', 'visible');
        } else {
          backBtn.classList.add('opacity-0', 'invisible', 'pointer-events-none');
          backBtn.classList.remove('opacity-100', 'visible');
        }
      });

      backBtn.addEventListener('click', () => {
        window.scrollTo({ top: 0, behavior: 'smooth' });
      });

      // (optional) highlight current section in TOC – not strictly needed but nice
      // we could add intersection observer, but keep it minimal.
    })();
  </script>

  <!-- small style fix for anchor offset (already used class anchor-offset) -->
</body>
</html>