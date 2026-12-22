<template>
  <AppLayout>
    <div class="space-y-6 pb-12">
      <!-- Title & Backup Action -->
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <h2 class="text-2xl font-black text-slate-900 tracking-tight">Settings &amp; Backups</h2>
        <BackupButton :show-timestamp="true" timestamp-position="beside" />
      </div>

      <!-- Clean 2-Card Backup Overview -->
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
        <div class="bg-white/90 p-5 rounded-2xl border border-pink-100 shadow-glam">
          <div class="flex items-center space-x-2 text-pink-600 font-bold mb-2">
            <Mail class="w-4 h-4" />
            <span class="uppercase tracking-wider text-[10px]">Backup Email</span>
          </div>
          <div class="text-base font-extrabold text-slate-900 truncate">
            {{ system.backup_recipient || 'Fatumaalibarakadobo@gmail.com' }}
          </div>
          <div class="text-slate-500 mt-1">Daily automated backup at <strong>21:00</strong></div>
        </div>

        <div class="bg-white/90 p-5 rounded-2xl border border-pink-100 shadow-glam">
          <div class="flex items-center space-x-2 text-emerald-600 font-bold mb-2">
            <Database class="w-4 h-4" />
            <span class="uppercase tracking-wider text-[10px]">Data Status</span>
          </div>
          <div class="text-base font-extrabold text-emerald-600">{{ system.integrity_status }}</div>
          <div class="text-slate-500 mt-1">Size: <strong class="font-mono text-slate-800">{{ system.sqlite_size }}</strong></div>
        </div>
      </div>

      <!-- One-Click Restore -->
      <div class="bg-white/95 rounded-2xl border border-pink-100 shadow-glam p-6 space-y-4">
        <h3 class="text-sm font-extrabold text-slate-900 tracking-tight flex items-center space-x-2">
          <Upload class="w-4 h-4 text-pink-600" />
          <span>Restore from Backup</span>
        </h3>

        <form @submit.prevent="submitRestore" class="grid grid-cols-1 md:grid-cols-3 gap-4 items-end text-xs">
          <div class="md:col-span-2">
            <label class="block font-semibold text-slate-700 mb-1.5">Backup File (.zip)</label>
            <input
              ref="restoreFileInput"
              type="file"
              accept=".zip,.json,.sqlite,.sqlite3,.db"
              @change="handleRestoreFileChange"
              class="w-full px-3 py-2 rounded-xl border border-pink-200 bg-pink-50/30 text-xs text-slate-700 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-pink-600 file:text-white hover:file:bg-pink-700 cursor-pointer"
            />
            <p v-if="restoreForm.errors.backup_file" class="mt-1 text-[11px] font-semibold text-rose-600">
              {{ restoreForm.errors.backup_file }}
            </p>
          </div>

          <div>
            <button
              type="submit"
              :disabled="!restoreForm.backup_file || restoreForm.processing"
              class="w-full py-2.5 px-4 bg-gradient-to-r from-pink-500 via-rose-500 to-pink-600 hover:from-pink-600 hover:to-rose-600 text-white font-bold rounded-xl shadow-glam transition-all active:scale-95 disabled:opacity-50 flex items-center justify-center space-x-2"
            >
              <Upload class="w-4 h-4" />
              <span>{{ restoreForm.processing ? 'Restoring...' : 'Restore Now' }}</span>
            </button>
          </div>
        </form>
      </div>

      <!-- Saved Backups Table -->
      <div class="bg-white/95 rounded-2xl border border-pink-100 shadow-glam overflow-hidden">
        <div class="p-5 border-b border-pink-100/80">
          <h3 class="text-sm font-bold text-slate-900 tracking-tight">Saved Backups</h3>
        </div>

        <div class="overflow-x-auto">
          <table class="w-full text-left text-xs text-slate-600">
            <thead class="bg-pink-50/60 text-slate-500 uppercase font-bold text-[10px] tracking-wider border-b border-pink-100">
              <tr>
                <th class="px-6 py-3.5">File</th>
                <th class="px-4 py-3.5">Date</th>
                <th class="px-4 py-3.5">Size</th>
                <th class="px-6 py-3.5 text-right">Download</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-pink-50">
              <tr
                v-for="b in backups"
                :key="b.filename"
                class="hover:bg-pink-50/20 transition-colors"
              >
                <td class="px-6 py-3.5 whitespace-nowrap font-mono font-bold text-slate-900">
                  {{ b.filename }}
                </td>
                <td class="px-4 py-3.5 whitespace-nowrap text-slate-700">
                  {{ b.created_at }}
                </td>
                <td class="px-4 py-3.5 whitespace-nowrap font-mono font-bold text-pink-700">
                  {{ b.formatted_size }}
                </td>
                <td class="px-6 py-3.5 whitespace-nowrap text-right">
                  <a
                    :href="b.download_url"
                    class="inline-flex items-center px-3 py-1.5 bg-white hover:bg-pink-50 border border-pink-200 text-pink-700 rounded-lg text-xs font-semibold shadow-xs transition-colors space-x-1"
                  >
                    <Download class="w-3.5 h-3.5" />
                    <span>Download</span>
                  </a>
                </td>
              </tr>

              <tr v-if="backups.length === 0">
                <td colspan="4" class="px-6 py-10 text-center text-slate-400">
                  No saved backups yet.
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import BackupButton from '@/Components/BackupButton.vue';
import {
  Database,
  Mail,
  Download,
  Upload,
} from 'lucide-vue-next';

defineProps({
  backups: Array,
  system: Object,
});

const restoreFileInput = ref(null);
const restoreForm = useForm({
  backup_file: null,
});

function handleRestoreFileChange(e) {
  restoreForm.backup_file = e.target.files?.[0] || null;
}

function submitRestore() {
  if (!restoreForm.backup_file) return;
  if (!confirm('Restore all hostel data from this backup file?')) {
    return;
  }
  restoreForm.post('/settings/backup/restore', {
    forceFormData: true,
    preserveScroll: true,
    onSuccess: () => {
      restoreForm.reset();
      if (restoreFileInput.value) restoreFileInput.value.value = '';
    },
  });
}
</script>
