<!-- Sidebar -->
<div class="w-80 bg-gray-900 text-white p-6 flex flex-col">
    <!-- Admin User Section -->
    <div class="mb-8 pb-8 border-b border-gray-700">
        <div class="flex items-center gap-3">
            <div
                class="w-10 h-10 bg-blue-500 rounded-full flex items-center justify-center text-white font-bold">
                A
            </div>
            <div>
                <p class="font-semibold text-sm">Admin User</p>
                <p class="text-xs text-gray-400">Administrator</p>
            </div>
        </div>
    </div>

    <!-- Navigation -->
    <div class="space-y-2 flex-1">
        <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider mb-4">Main Navigation</p>

        <a href="index.php" class="bg-blue-600 rounded px-4 py-3 flex items-center gap-3 cursor-pointer hover:bg-blue-700 transition-colors">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M3 12l2-3m0 0l7-4 7 4M5 9v7a1 1 0 001 1h12a1 1 0 001-1V9m-9 4l4 2.5"></path>
            </svg>
            <span class="text-sm font-medium">Dashboard</span>
        </a>

        <div class="menu-item">
            <button onclick="toggleMenu(this)" class="w-full px-4 py-3 flex items-center gap-3 cursor-pointer hover:bg-gray-800 rounded transition-colors bg-transparent border-none text-white">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m0 10v-4"></path>
                </svg>
                <span class="text-sm font-medium flex-1 text-left">Zone</span>
                <svg class="w-4 h-4 transform transition-transform menu-toggle" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M19 14l-7 7m0 0l-7-7m7 7V3"></path>
                </svg>
            </button>
            <div class="pl-8 space-y-2 mt-2 hidden menu-dropdown">
                <a href="create_zone.php" class="text-sm text-gray-400 hover:text-white cursor-pointer py-2 block">Create Zone</a>
                <a href="view_zone.php" class="text-sm text-gray-400 hover:text-white cursor-pointer py-2 block">View Zone</a>
            </div>
        </div>

        <div class="menu-item">
            <button onclick="toggleMenu(this)" class="w-full px-4 py-3 flex items-center gap-3 cursor-pointer hover:bg-gray-800 rounded transition-colors bg-transparent border-none text-white">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10">
                    </path>
                </svg>
                <span class="text-sm font-medium flex-1 text-left">Divisions</span>
                <svg class="w-4 h-4 transform transition-transform menu-toggle" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M19 14l-7 7m0 0l-7-7m7 7V3"></path>
                </svg>
            </button>
            <div class="pl-8 space-y-2 mt-2 hidden menu-dropdown">
                <a href="create_division.php" class="text-sm text-gray-400 hover:text-white cursor-pointer py-2 block">Create Division</a>
                <a href="view_division.php" class="text-sm text-gray-400 hover:text-white cursor-pointer py-2 block">View Divisions</a>
            </div>
        </div>

        <div class="menu-item">
            <button onclick="toggleMenu(this)" class="w-full px-4 py-3 flex items-center gap-3 cursor-pointer hover:bg-gray-800 rounded transition-colors bg-transparent border-none text-white">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4">
                    </path>
                </svg>
                <span class="text-sm font-medium flex-1 text-left">Stations</span>
                <svg class="w-4 h-4 transform transition-transform menu-toggle" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M19 14l-7 7m0 0l-7-7m7 7V3"></path>
                </svg>
            </button>
            <div class="pl-8 space-y-2 mt-2 hidden menu-dropdown">
                <a href="create_station.php" class="text-sm text-gray-400 hover:text-white cursor-pointer py-2 block">Create Station</a>
                <a href="view_station.php" class="text-sm text-gray-400 hover:text-white cursor-pointer py-2 block">View Stations</a>
            </div>
        </div>

        <div class="menu-item">
            <button onclick="toggleMenu(this)" class="w-full px-4 py-3 flex items-center gap-3 cursor-pointer hover:bg-gray-800 rounded transition-colors bg-transparent border-none text-white">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M12 4.354a4 4 0 110 5.292M15 12H9m6 0a6 6 0 11-12 0 6 6 0 0112 0z"></path>
                </svg>
                <span class="text-sm font-medium flex-1 text-left">Users</span>
                <svg class="w-4 h-4 transform transition-transform menu-toggle" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M19 14l-7 7m0 0l-7-7m7 7V3"></path>
                </svg>
            </button>
            <div class="pl-8 space-y-2 mt-2 hidden menu-dropdown">
                <a href="create_user.php" class="text-sm text-gray-400 hover:text-white cursor-pointer py-2 block">Create User</a>
                <a href="view_user.php" class="text-sm text-gray-400 hover:text-white cursor-pointer py-2 block">View Users</a>
            </div>
        </div>

        <div class="menu-item">
            <button onclick="toggleMenu(this)" class="w-full px-4 py-3 flex items-center gap-3 cursor-pointer hover:bg-gray-800 rounded transition-colors bg-transparent border-none text-white">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                </svg>
                <span class="text-sm font-medium flex-1 text-left">Billing</span>
                <svg class="w-4 h-4 transform transition-transform menu-toggle" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M19 14l-7 7m0 0l-7-7m7 7V3"></path>
                </svg>
            </button>
            <div class="pl-8 space-y-2 mt-2 hidden menu-dropdown">
                <a href="view_billing_conditions.php" class="text-sm text-gray-400 hover:text-white cursor-pointer py-2 block">Score Conditions</a>
            </div>
        </div>

        

        <div class="menu-item">
            <button onclick="toggleMenu(this)" class="w-full px-4 py-3 flex items-center gap-3 cursor-pointer hover:bg-gray-800 rounded transition-colors bg-transparent border-none text-white">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M7 8h10M7 12h4m1 8l-4-4H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v12a2 2 0 01-2 2h-3l-4 4z">
                    </path>
                </svg>
                <span class="text-sm font-medium flex-1 text-left">Feedback</span>
                <svg class="w-4 h-4 transform transition-transform menu-toggle" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M19 14l-7 7m0 0l-7-7m7 7V3"></path>
                </svg>
            </button>
            <div class="pl-8 space-y-2 mt-2 hidden menu-dropdown">
                <div class="menu-item">
                    <button onclick="toggleSubMenu(this)" class="w-full px-0 py-2 flex items-center gap-2 cursor-pointer hover:text-white transition-colors bg-transparent border-none text-gray-400 text-sm font-medium">
                        <span class="flex-1 text-left">Feedback Station</span>
                        <svg class="w-4 h-4 transform transition-transform sub-menu-toggle" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                        </svg>
                    </button>
                    <div class="pl-5 space-y-1 mt-1 hidden sub-menu-dropdown">
                        <a href="create_feedback_station.php" class="text-sm text-gray-400 hover:text-white cursor-pointer py-1 block">Create Station</a>
                        <a href="view_feedback_station.php" class="text-sm text-gray-400 hover:text-white cursor-pointer py-1 block">View Station</a>
                    </div>
                </div>

                <div class="menu-item">
                    <button onclick="toggleSubMenu(this)" class="w-full px-0 py-2 flex items-center gap-2 cursor-pointer hover:text-white transition-colors bg-transparent border-none text-gray-400 text-sm font-medium">
                        <span class="flex-1 text-left">Feedback Users</span>
                        <svg class="w-4 h-4 transform transition-transform sub-menu-toggle" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                        </svg>
                    </button>
                    <div class="pl-5 space-y-1 mt-1 hidden sub-menu-dropdown">
                        <a href="create_feedback_user.php" class="text-sm text-gray-400 hover:text-white cursor-pointer py-1 block">Create User</a>
                        <a href="view_feedback_user.php" class="text-sm text-gray-400 hover:text-white cursor-pointer py-1 block">View User</a>
                    </div>
                </div>

                <div class="menu-item">
                    <button onclick="toggleSubMenu(this)" class="w-full px-0 py-2 flex items-center gap-2 cursor-pointer hover:text-white transition-colors bg-transparent border-none text-gray-400 text-sm font-medium">
                        <span class="flex-1 text-left">Feedback Questions</span>
                        <svg class="w-4 h-4 transform transition-transform sub-menu-toggle" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                        </svg>
                    </button>
                    <div class="pl-5 space-y-1 mt-1 hidden sub-menu-dropdown">
                        <a href="create_feedback_question.php" class="text-sm text-gray-400 hover:text-white cursor-pointer py-1 block">Create Question</a>
                        <a href="view_feedback_question.php" class="text-sm text-gray-400 hover:text-white cursor-pointer py-1 block">View Question</a>
                    </div>
                </div>

                <div class="menu-item">
                    <button onclick="toggleSubMenu(this)" class="w-full px-0 py-2 flex items-center gap-2 cursor-pointer hover:text-white transition-colors bg-transparent border-none text-gray-400 text-sm font-medium">
                        <span class="flex-1 text-left">Rating Parameters</span>
                        <svg class="w-4 h-4 transform transition-transform sub-menu-toggle" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                        </svg>
                    </button>
                    <div class="pl-5 space-y-1 mt-1 hidden sub-menu-dropdown">
                        <a href="create_feedback_rating_parameter.php" class="text-sm text-gray-400 hover:text-white cursor-pointer py-1 block">Create Rating Parameter</a>
                        <a href="view_feedback_rating_parameter.php" class="text-sm text-gray-400 hover:text-white cursor-pointer py-1 block">View Rating Parameters</a>
                    </div>
                </div>
            </div>
        </div>

        <div class="menu-item">
            <button onclick="toggleMenu(this)" class="w-full px-4 py-3 flex items-center gap-3 cursor-pointer hover:bg-gray-800 rounded transition-colors bg-transparent border-none text-white">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7h18M3 12h18M3 17h18"></path>
                </svg>
                <span class="text-sm font-medium flex-1 text-left">Subscriptions</span>
                <svg class="w-4 h-4 transform transition-transform menu-toggle" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 14l-7 7m0 0l-7-7m7 7V3"></path>
                </svg>
            </button>
            <div class="pl-8 space-y-2 mt-2 hidden menu-dropdown">
                <a href="add_subscription.php" class="text-sm text-gray-400 hover:text-white cursor-pointer py-2 block">Add Subscription</a>
                <a href="view_subscriptions.php" class="text-sm text-gray-400 hover:text-white cursor-pointer py-2 block">View Subscriptions</a>
            </div>
        </div>
    </div>
</div>

<script>
function toggleMenu(button) {
    const menuItem = button.closest('.menu-item');
    const dropdown = menuItem.querySelector('.menu-dropdown');
    const toggle = button.querySelector('.menu-toggle');
    
    // Close other open menus
    document.querySelectorAll('.menu-item').forEach(item => {
        if (item !== menuItem) {
            const otherDropdown = item.querySelector('.menu-dropdown');
            const otherToggle = item.querySelector('.menu-toggle');
            if (otherDropdown && otherToggle) {
                otherDropdown.classList.add('hidden');
                otherToggle.classList.remove('rotate-180');
            }
        }
    });
    
    // Toggle current menu
    dropdown.classList.toggle('hidden');
    toggle.classList.toggle('rotate-180');
}

function toggleSubMenu(button) {
    const menuItem = button.closest('.menu-item');
    const dropdown = menuItem.querySelector('.sub-menu-dropdown');
    const toggle = button.querySelector('.sub-menu-toggle');

    dropdown.classList.toggle('hidden');
    toggle.classList.toggle('rotate-180');
}
</script>

