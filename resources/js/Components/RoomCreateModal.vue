<template>
  <div v-if="show" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/40 backdrop-blur-xs">
    <div class="bg-white rounded-3xl border border-pink-100 shadow-glam-lg w-full max-w-lg overflow-hidden flex flex-col max-h-[90vh]">
      <!-- Header -->
      <div class="px-6 py-5 border-b border-pink-100 flex items-center justify-between bg-gradient-to-r from-pink-50/50 to-white">
        <div>
          <h3 class="text-base font-extrabold text-slate-900 tracking-tight">Register Hostel Rooms</h3>
          <p class="text-xs text-pink-600 font-semibold">Cyclemat Hostel &bull; Add a single room or register in bulk</p>
        </div>
        <button
          type="button"
          @click="$emit('close')"
          class="w-8 h-8 rounded-full bg-pink-50 hover:bg-pink-100 text-pink-700 font-bold flex items-center justify-center transition-colors"
        >
          &times;
        </button>
      </div>

      <!-- Mode Switcher Tabs -->
      <div class="px-6 pt-4 flex space-x-2 border-b border-pink-50">
        <button
          type="button"
          @click="tab = 'single'"
          :class="[
            tab === 'single' ? 'bg-pink-600 text-white font-bold shadow-xs' : 'bg-pink-50 text-slate-600 hover:bg-pink-100',
            'px-4 py-2 rounded-t-xl text-xs transition-all'
          ]"
        >
          Single Room
        </button>
        <button
          type="button"
          @click="tab = 'bulk'"
          :class="[
            tab === 'bulk' ? 'bg-pink-600 text-white font-bold shadow-xs' : 'bg-pink-50 text-slate-600 hover:bg-pink-100',
            'px-4 py-2 rounded-t-xl text-xs transition-all'
          ]"
        >
          Bulk Registration
        </button>
      </div>

      <!-- Single Room Form -->
      <form v-if="tab === 'single'" @submit.prevent="submitSingle" class="p-6 overflow-y-auto space-y-4 text-xs">
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="block font-semibold text-slate-700 mb-1">Block *</label>
            <select
              v-model="singleForm.block_id"
              @change="syncSinglePrice"
              class="w-full px-3 py-2.5 rounded-xl border border-pink-100 focus:border-pink-300 outline-none bg-white font-medium"
            >
              <option v-for="b in blocks" :key="b.id" :value="b.id">{{ b.name }}</option>
            </select>
          </div>
          <div>
            <label class="block font-semibold text-slate-700 mb-1">Floor Number *</label>
            <input
              v-model.number="singleForm.floor_number"
              type="number"
              min="1"
              max="50"
              required
              class="w-full px-3 py-2.5 rounded-xl border border-pink-100 focus:border-pink-300 outline-none"
            />
          </div>
        </div>

        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="block font-semibold text-slate-700 mb-1">Room Number *</label>
            <input
              v-model="singleForm.room_number"
              type="text"
              required
              placeholder="e.g. 101, A-12"
              class="w-full px-3 py-2.5 rounded-xl border border-pink-100 focus:border-pink-300 outline-none font-mono"
            />
            <p v-if="singleForm.errors.room_number" class="mt-1 text-[11px] font-semibold text-rose-600">{{ singleForm.errors.room_number }}</p>
          </div>
          <div>
            <label class="block font-semibold text-slate-700 mb-1">Monthly Rent (UGX) *</label>
            <input
              v-model.number="singleForm.base_price"
              type="number"
              min="0"
              required
              class="w-full px-3 py-2.5 rounded-xl border border-pink-100 focus:border-pink-300 outline-none font-mono"
            />
          </div>
        </div>

        <div>
          <label class="block font-semibold text-slate-700 mb-1">Notes (Optional)</label>
          <input
            v-model="singleForm.notes"
            type="text"
            placeholder="e.g. Self-contained, balcony, study desk"
            class="w-full px-3 py-2.5 rounded-xl border border-pink-100 focus:border-pink-300 outline-none"
          />
        </div>

        <div class="pt-3 border-t border-pink-100 flex justify-end space-x-2">
          <button type="button" @click="$emit('close')" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 font-semibold hover:bg-slate-50">Cancel</button>
          <button type="submit" :disabled="singleForm.processing" class="px-5 py-2 rounded-xl bg-pink-600 hover:bg-pink-700 text-white font-bold shadow-glam disabled:opacity-50">
            {{ singleForm.processing ? 'Registering...' : 'Register Room' }}
          </button>
        </div>
      </form>

      <!-- Bulk Room Form -->
      <form v-else @submit.prevent="submitBulk" class="p-6 overflow-y-auto space-y-4 text-xs">
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="block font-semibold text-slate-700 mb-1">Block *</label>
            <select
              v-model="bulkForm.block_id"
              @change="syncBulkPrice"
              class="w-full px-3 py-2.5 rounded-xl border border-pink-100 focus:border-pink-300 outline-none bg-white font-medium"
            >
              <option v-for="b in blocks" :key="b.id" :value="b.id">{{ b.name }}</option>
            </select>
          </div>
          <div>
            <label class="block font-semibold text-slate-700 mb-1">Floor Number *</label>
            <input
              v-model.number="bulkForm.floor_number"
              type="number"
              min="1"
              max="50"
              required
              class="w-full px-3 py-2.5 rounded-xl border border-pink-100 focus:border-pink-300 outline-none"
            />
          </div>
        </div>

        <!-- Bulk Mode -->
        <div class="grid grid-cols-2 gap-2">
          <button
            type="button"
            @click="bulkForm.mode = 'range'"
            :class="[bulkForm.mode === 'range' ? 'bg-pink-50 border-pink-400 text-pink-700 font-bold' : 'bg-white border-slate-200 text-slate-600', 'p-2 rounded-xl border text-center']"
          >
            Number Range (e.g. 101–110)
          </button>
          <button
            type="button"
            @click="bulkForm.mode = 'list'"
            :class="[bulkForm.mode === 'list' ? 'bg-pink-50 border-pink-400 text-pink-700 font-bold' : 'bg-white border-slate-200 text-slate-600', 'p-2 rounded-xl border text-center']"
          >
            Comma-Separated List
          </button>
        </div>

        <div v-if="bulkForm.mode === 'range'" class="grid grid-cols-3 gap-3">
          <div>
            <label class="block font-semibold text-slate-700 mb-1">Prefix (Opt)</label>
            <input v-model="bulkForm.prefix" type="text" placeholder="e.g. A-" class="w-full px-3 py-2 rounded-xl border border-pink-100 font-mono outline-none" />
          </div>
          <div>
            <label class="block font-semibold text-slate-700 mb-1">Start # *</label>
            <input v-model.number="bulkForm.start_number" type="number" min="1" required class="w-full px-3 py-2 rounded-xl border border-pink-100 font-mono outline-none" />
          </div>
          <div>
            <label class="block font-semibold text-slate-700 mb-1">Count *</label>
            <input v-model.number="bulkForm.count" type="number" min="1" max="100" required class="w-full px-3 py-2 rounded-xl border border-pink-100 font-mono outline-none" />
          </div>
        </div>

        <div v-else>
          <label class="block font-semibold text-slate-700 mb-1">Room Numbers (comma or space separated) *</label>
          <textarea
            v-model="bulkForm.room_numbers"
            rows="3"
            placeholder="e.g. 101, 102, 103, 104, 105"
            class="w-full px-3 py-2 rounded-xl border border-pink-100 font-mono outline-none"
          ></textarea>
          <p v-if="bulkForm.errors.room_numbers" class="mt-1 text-[11px] font-semibold text-rose-600">{{ bulkForm.errors.room_numbers }}</p>
        </div>

        <div>
          <label class="block font-semibold text-slate-700 mb-1">Monthly Rent per Room (UGX) *</label>
          <input
            v-model.number="bulkForm.base_price"
            type="number"
            min="0"
            required
            class="w-full px-3 py-2.5 rounded-xl border border-pink-100 font-mono outline-none"
          />
        </div>

        <div class="pt-3 border-t border-pink-100 flex justify-end space-x-2">
          <button type="button" @click="$emit('close')" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 font-semibold hover:bg-slate-50">Cancel</button>
          <button type="submit" :disabled="bulkForm.processing" class="px-5 py-2 rounded-xl bg-gradient-to-r from-pink-500 to-rose-600 text-white font-bold shadow-glam disabled:opacity-50">
            {{ bulkForm.processing ? 'Registering...' : 'Bulk Register Rooms' }}
          </button>
        </div>
      </form>
    </div>
  </div>
</template>

<script setup>
import { ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';

const props = defineProps({
  show: Boolean,
  blocks: Array,
  defaultBlockId: Number,
});

const emit = defineEmits(['close']);
const tab = ref('single');

const singleForm = useForm({
  block_id: props.defaultBlockId || props.blocks?.[0]?.id || 1,
  floor_number: 1,
  room_number: '',
  base_price: 420000,
  status: 'vacant',
  notes: '',
});

const bulkForm = useForm({
  block_id: props.defaultBlockId || props.blocks?.[0]?.id || 1,
  floor_number: 1,
  mode: 'range',
  prefix: '',
  start_number: 101,
  count: 6,
  room_numbers: '',
  base_price: 420000,
  notes: '',
});

function syncSinglePrice() {
  const b = props.blocks?.find(x => x.id === singleForm.block_id);
  if (b?.default_monthly_price) singleForm.base_price = b.default_monthly_price;
}

function syncBulkPrice() {
  const b = props.blocks?.find(x => x.id === bulkForm.block_id);
  if (b?.default_monthly_price) bulkForm.base_price = b.default_monthly_price;
}

watch(() => props.show, (shown) => {
  if (shown) {
    singleForm.clearErrors();
    bulkForm.clearErrors();
    if (props.defaultBlockId) {
      singleForm.block_id = props.defaultBlockId;
      bulkForm.block_id = props.defaultBlockId;
      syncSinglePrice();
      syncBulkPrice();
    }
  }
});

function submitSingle() {
  singleForm.post('/rooms', {
    preserveScroll: true,
    onSuccess: () => {
      singleForm.room_number = '';
      singleForm.notes = '';
      emit('close');
    },
  });
}

function submitBulk() {
  bulkForm.post('/rooms/bulk', {
    preserveScroll: true,
    onSuccess: () => {
      bulkForm.room_numbers = '';
      emit('close');
    },
  });
}
</script>
