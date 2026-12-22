<template>
  <div class="min-h-screen bg-gradient-to-br from-pink-50 via-rose-50 to-pink-100 flex items-center justify-center p-4 font-sans">
    <!-- Background decorative blobs -->
    <div class="fixed inset-0 overflow-hidden pointer-events-none">
      <div class="absolute -top-32 -left-32 w-96 h-96 bg-pink-300/20 rounded-full blur-3xl animate-pulse"></div>
      <div class="absolute -bottom-32 -right-32 w-96 h-96 bg-rose-300/20 rounded-full blur-3xl animate-pulse" style="animation-delay: 1s"></div>
      <div class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-64 h-64 bg-pink-200/15 rounded-full blur-2xl"></div>
    </div>

    <div class="relative w-full max-w-md">
      <!-- Logo & Brand -->
      <div class="text-center mb-8">
        <div class="inline-flex items-center justify-center w-16 h-16 rounded-2xl bg-gradient-to-tr from-pink-500 via-rose-400 to-pink-300 shadow-lg shadow-pink-300/40 mb-4">
          <span class="text-white font-black text-2xl">CH</span>
        </div>
        <h1 class="text-2xl font-black text-slate-900 tracking-tight">CYCLEMAT HOSTEL</h1>
        <p class="text-xs font-semibold text-pink-600 uppercase tracking-widest mt-1">Makerere Kikoni &bull; Management System</p>
      </div>

      <!-- Login Card -->
      <div class="bg-white/80 backdrop-blur-xl rounded-3xl border border-pink-100/80 shadow-2xl shadow-pink-200/30 p-8">
        <div class="mb-6">
          <h2 class="text-lg font-extrabold text-slate-900">Admin Sign In</h2>
          <p class="text-xs text-slate-500 mt-1">Enter your credentials to access the system</p>
        </div>

        <form @submit.prevent="submitLogin" class="space-y-4">
          <!-- Email Field -->
          <div>
            <label for="email" class="block text-xs font-semibold text-slate-700 mb-1.5">Email Address</label>
            <div class="relative">
              <div class="absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
              </div>
              <input
                id="email"
                v-model="form.email"
                type="email"
                autocomplete="email"
                placeholder="admin@example.com"
                :class="[
                  errors.email ? 'border-red-300 bg-red-50/20 ring-1 ring-red-200' : 'border-pink-100 focus:border-pink-400 focus:ring-2 focus:ring-pink-200/50',
                  'w-full pl-10 pr-4 py-3 rounded-xl border bg-white/70 text-xs text-slate-800 placeholder-slate-400 outline-none transition-all'
                ]"
              />
            </div>
            <p v-if="errors.email" class="mt-1.5 text-[11px] text-rose-600 font-semibold flex items-center space-x-1">
              <span>⚠</span><span>{{ errors.email }}</span>
            </p>
          </div>

          <!-- Password Field -->
          <div>
            <label for="password" class="block text-xs font-semibold text-slate-700 mb-1.5">Password</label>
            <div class="relative">
              <div class="absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
              </div>
              <input
                id="password"
                v-model="form.password"
                :type="showPassword ? 'text' : 'password'"
                autocomplete="current-password"
                placeholder="Enter your password"
                :class="[
                  errors.password ? 'border-red-300 bg-red-50/20 ring-1 ring-red-200' : 'border-pink-100 focus:border-pink-400 focus:ring-2 focus:ring-pink-200/50',
                  'w-full pl-10 pr-11 py-3 rounded-xl border bg-white/70 text-xs text-slate-800 placeholder-slate-400 outline-none transition-all'
                ]"
              />
              <button
                type="button"
                @click="showPassword = !showPassword"
                class="absolute right-3.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-pink-600 transition-colors"
              >
                <svg v-if="showPassword" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/></svg>
                <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
              </button>
            </div>
            <p v-if="errors.password" class="mt-1.5 text-[11px] text-rose-600 font-semibold flex items-center space-x-1">
              <span>⚠</span><span>{{ errors.password }}</span>
            </p>
          </div>

          <!-- Remember Me -->
          <div class="flex items-center space-x-2">
            <input
              id="remember"
              v-model="form.remember"
              type="checkbox"
              class="rounded text-pink-600 focus:ring-pink-300 w-4 h-4 border-pink-200"
            />
            <label for="remember" class="text-xs text-slate-600 cursor-pointer select-none">Keep me signed in</label>
          </div>

          <!-- Submit Button -->
          <button
            type="submit"
            :disabled="loading"
            class="w-full py-3.5 bg-gradient-to-r from-pink-500 via-rose-500 to-pink-600 hover:from-pink-600 hover:to-rose-600 text-white font-bold text-sm rounded-xl shadow-lg shadow-pink-300/40 hover:shadow-pink-400/50 transition-all duration-200 active:scale-95 disabled:opacity-60 disabled:cursor-not-allowed flex items-center justify-center space-x-2"
          >
            <svg v-if="loading" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"/></svg>
            <span>{{ loading ? 'Signing In...' : 'Sign In to Dashboard' }}</span>
          </button>
        </form>

        <!-- Security note -->
        <div class="mt-6 pt-5 border-t border-pink-50 text-center">
          <div class="flex items-center justify-center space-x-1.5 text-[11px] text-slate-400">
            <svg class="w-3.5 h-3.5 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
            <span>Secured admin-only access • Cyclemat Hostel Management</span>
          </div>
        </div>
      </div>

      <p class="text-center text-[11px] text-slate-400 mt-6">
        © {{ new Date().getFullYear() }} Cyclemat Hostel &bull; Makerere Kikoni &bull; Tel: Fatuma 0774067242 / 0702368032
      </p>
    </div>
  </div>
</template>

<script setup>
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';

const form = ref({
  email: '',
  password: '',
  remember: false,
});

const loading = ref(false);
const showPassword = ref(false);
const errors = ref({});

function submitLogin() {
  errors.value = {};
  if (!form.value.email) {
    errors.value.email = 'Email address is required.';
    return;
  }
  if (!form.value.password) {
    errors.value.password = 'Password is required.';
    return;
  }

  loading.value = true;
  router.post('/login', form.value, {
    onError: (errs) => {
      errors.value = errs || {};
      loading.value = false;
    },
    onFinish: () => {
      loading.value = false;
    },
  });
}
</script>
