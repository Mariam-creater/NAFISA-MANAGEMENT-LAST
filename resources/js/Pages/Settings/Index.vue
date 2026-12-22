<template>
  <AppLayout>
    <div class="space-y-6 pb-12">
      <!-- Title -->
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h2 class="text-2xl font-black text-slate-900 tracking-tight">System Controls &amp; Gmail Cloud Vault</h2>
          <p class="text-xs text-slate-500 mt-1">Cyclemat Hostel &bull; Automated Gmail backups &amp; one-click database restore</p>
        </div>
        <BackupButton :show-timestamp="true" timestamp-position="beside" />
      </div>

      <!-- System Health Diagnostics Grid -->
      <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-xs">
        <div class="bg-white/90 p-5 rounded-2xl border border-pink-100 shadow-glam">
          <div class="flex items-center space-x-2 text-emerald-600 font-bold mb-2">
            <Database class="w-4 h-4" />
            <span class="uppercase tracking-wider text-[10px]">Database Engine</span>
          </div>
          <div class="text-base font-extrabold text-slate-900">{{ system.db_engine || 'SQLite 3 (Local-First)' }}</div>
          <div class="text-slate-500 mt-1">Integrity Status: <strong class="text-emerald-600">{{ system.integrity_status }}</strong></div>
          <div class="text-slate-400 text-[10px] mt-0.5">Database Size: {{ system.sqlite_size }}</div>
        </div>

        <div class="bg-white/90 p-5 rounded-2xl border border-pink-100 shadow-glam">
          <div class="flex items-center space-x-2 text-pink-600 font-bold mb-2">
            <Mail class="w-4 h-4" />
            <span class="uppercase tracking-wider text-[10px]">Gmail Cloud Vault</span>
          </div>
          <div class="text-base font-extrabold text-slate-900">Automated Weekly ZIP</div>
          <div class="text-slate-500 mt-1">Schedule: <strong>Every Friday @ 21:00</strong></div>
          <div class="text-slate-400 text-[10px] mt-0.5">Target: {{ system.backup_recipient || 'Default Admin Email' }}</div>
        </div>

        <div class="bg-white/90 p-5 rounded-2xl border border-pink-100 shadow-glam">
          <div class="flex items-center space-x-2 text-purple-600 font-bold mb-2">
            <Cpu class="w-4 h-4" />
            <span class="uppercase tracking-wider text-[10px]">Desktop Runtime</span>
          </div>
          <div class="text-base font-extrabold text-slate-900">NativePHP Electron Bridge</div>
          <div class="text-slate-500 mt-1">PHP Version: <strong>{{ system.php_version }}</strong></div>
          <div class="text-slate-400 text-[10px] mt-0.5">Laravel Version: {{ system.laravel_version }}</div>
        </div>
      </div>

      <!-- One-Click Database Restore Section -->
      <div class="bg-white/95 rounded-2xl border border-pink-100 shadow-glam p-6 space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-pink-100/80 pb-4">
          <div>
            <h3 class="text-sm font-extrabold text-slate-900 tracking-tight flex items-center space-x-2">
              <Upload class="w-4 h-4 text-pink-600" />
              <span>Restore Database from Backup (Gmail ZIP / MySQL Snapshot)</span>
            </h3>
            <p class="text-[11px] text-slate-500 mt-0.5">
              Upload a <code class="font-mono text-pink-700">.zip</code> backup downloaded from Gmail (<strong class="text-slate-700">{{ system.backup_recipient }}</strong>), a <code class="font-mono text-pink-700">.json</code> snapshot, or a <code class="font-mono text-pink-700">.sqlite</code> file. A safety copy of your current MySQL data is created automatically before restoring.
            </p>
          </div>
        </div>

        <form @submit.prevent="submitRestore" class="grid grid-cols-1 md:grid-cols-3 gap-4 items-end text-xs">
          <div class="md:col-span-2">
            <label class="block font-semibold text-slate-700 mb-1.5">Select Backup File (.zip, .json, or .sqlite) *</label>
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
              <span>{{ restoreForm.processing ? 'Restoring Database...' : 'Restore Database Now' }}</span>
            </button>
          </div>
        </form>

        <!-- Quick Restore Guide -->
        <div class="bg-pink-50/50 border border-pink-100 rounded-xl p-4 text-[11px] text-slate-600 space-y-1">
          <div class="font-bold text-pink-700 uppercase tracking-wider text-[10px]">Quick Restore Guide (From Gmail Backup)</div>
          <ol class="list-decimal list-inside space-y-0.5">
            <li>Open Gmail (<strong class="text-slate-800">Fatumaalibarakadobo@gmail.com</strong>) and search for <em>"Cyclemat Hostel Cloud Backup"</em>.</li>
            <li>Download the latest attached <code class="font-mono">CyclematHostel_Backup_YYYY-MM-DD.zip</code> file.</li>
            <li>Select the downloaded <code class="font-mono">.zip</code> file above and click <strong>Restore Database Now</strong>.</li>
            <li>Wait for confirmation — all tenants, rooms, and receipts will be restored immediately with caches cleared.</li>
          </ol>
        </div>
      </div>

      <!-- Backup Archives History Table -->
      <div class="bg-white/95 rounded-2xl border border-pink-100 shadow-glam overflow-hidden">
        <div class="p-5 border-b border-pink-100/80 flex items-center justify-between">
          <div>
            <h3 class="text-sm font-bold text-slate-900 tracking-tight">Cloud ZIP Archives Storage</h3>
            <p class="text-[11px] text-slate-500 mt-0.5">Retains up to 5 rolling verified backups locally in addition to Gmail dispatches</p>
          </div>
        </div>

        <div class="overflow-x-auto">
          <table class="w-full text-left text-xs text-slate-600">
            <thead class="bg-pink-50/60 text-slate-500 uppercase font-bold text-[10px] tracking-wider border-b border-pink-100">
              <tr>
                <th class="px-6 py-3.5">Archive Filename</th>
                <th class="px-4 py-3.5">Creation Timestamp</th>
                <th class="px-4 py-3.5">Compressed Size</th>
                <th class="px-4 py-3.5">Content Scope</th>
                <th class="px-6 py-3.5 text-right">Download Archive</th>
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
                <td class="px-4 py-3.5 whitespace-nowrap text-slate-500">
                  Database Snapshot + Media Storage (Avatars, IDs, Receipts)
                </td>
                <td class="px-6 py-3.5 whitespace-nowrap text-right">
                  <a
                    :href="b.download_url"
                    class="inline-flex items-center px-3 py-1.5 bg-white hover:bg-pink-50 border border-pink-200 text-pink-700 rounded-lg text-xs font-semibold shadow-xs transition-colors space-x-1"
                  >
                    <Download class="w-3.5 h-3.5" />
                    <span>Download ZIP</span>
                  </a>
                </td>
              </tr>

              <tr v-if="backups.length === 0">
                <td colspan="5" class="px-6 py-12 text-center text-slate-400">
                  No backup archives generated yet. Click "Trigger Cloud Backup Now" above.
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
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import BackupButton from '@/Components/BackupButton.vue';
import {
  Database,
  Mail,
  Cpu,
  Download,
  Upload,
} from 'lucide-vue-next';

const props = defineProps({
  backups: Array,
  system: Object,
});

const backingUp = ref(false);
const restoreFileInput = ref(null);
const restoreForm = useForm({
  backup_file: null,
});

function handleRestoreFileChange(e) {
  restoreForm.backup_file = e.target.files?.[0] || null;
}

function submitRestore() {
  if (!restoreForm.backup_file) return;
  if (!confirm('Restore database from this backup file? A safety copy of your current database will be saved automatically before overwriting.')) {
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

function triggerBackupNow() {
  backingUp.value = true;
  router.post('/backup/trigger', {}, {
    onFinish: () => {
      backingUp.value = false;
    }
  });
}
</script>
