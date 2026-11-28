<script setup>
import { reactive, ref, watch } from 'vue'
import { VForm } from 'vuetify/components/VForm'

const props = defineProps({
  isDialogOpen: { type: Boolean, required: true },
  mode: { type: String, default: 'create' },
  reportData: { type: Object, default: () => ({}) },
})

const emit = defineEmits(['update:isDialogOpen', 'saved'])

const refVForm = ref()
const isSaving = ref(false)
const errorMessage = ref('')
const studentsList = ref([])
const loadingStudents = ref(false)

const form = reactive({
  id: null,
  admin_student_id: null,
  unit: 'SD',
  academic_year: '2024/2025',
  semester_label: 'Semester 1',
  order_number: 1,
  title: '',
  notes: '',
  file: null,
})

const unitOptions = [
  { title: 'SD (Sekolah Dasar)', value: 'SD' },
  { title: 'SLTP (SMP)', value: 'SLTP' },
  { title: 'SLTA (SMA/SMK)', value: 'SLTA' },
]

const semesterSuggestions = [
  'Semester 1',
  'Semester 2',
  'Semester 1 & 2 (Gabungan)',
  'Semester 3',
  'Semester 4',
  'Semester 3 & 4 (Gabungan)',
  'Semester 5',
  'Semester 6',
  'Semester 5 & 6 (Gabungan)',
  'Lengkap (Semua Semester)',
]

// Fetch students
const fetchStudents = async () => {
  loadingStudents.value = true
  try {
    const res = await $api('/students')

    studentsList.value = res.data || []
  } catch (err) {
    console.error('Failed to fetch students:', err)
  } finally {
    loadingStudents.value = false
  }
}

watch(
  () => props.isDialogOpen,
  val => {
    if (val) {
      if (studentsList.value.length === 0) {
        fetchStudents()
      }
      errorMessage.value = ''
      if (props.mode === 'edit' && props.reportData) {
        form.id = props.reportData.id
        form.admin_student_id = props.reportData.admin_student_id
        form.unit = props.reportData.unit || 'SD'
        form.academic_year = props.reportData.academic_year || '2024/2025'
        form.semester_label = props.reportData.semester_label || 'Semester 1'
        form.order_number = props.reportData.order_number || 1
        form.title = props.reportData.title || ''
        form.notes = props.reportData.notes || ''
        form.file = null
      } else {
        form.id = null
        form.admin_student_id = null
        form.unit = 'SD'
        form.academic_year = '2024/2025'
        form.semester_label = 'Semester 1'
        form.order_number = 1
        form.title = ''
        form.notes = ''
        form.file = null
      }
    }
  },
)

const closeDialog = () => {
  emit('update:isDialogOpen', false)
}

const onSubmit = async () => {
  if (isSaving.value) return

  let fileToUpload = null
  if (Array.isArray(form.file)) {
    fileToUpload = form.file.length > 0 ? form.file[0] : null
  } else if (form.file instanceof File) {
    fileToUpload = form.file
  } else if (form.file) {
    fileToUpload = form.file
  }

  if (props.mode === 'create' && !fileToUpload) {
    errorMessage.value = 'Berkas PDF wajib diunggah untuk rapor baru.'
    
    return
  }

  let studentId = form.admin_student_id
  if (typeof studentId === 'object' && studentId !== null) {
    studentId = studentId.id
  }

  if (!studentId) {
    errorMessage.value = 'Siswa wajib dipilih.'
    
    return
  }

  isSaving.value = true
  errorMessage.value = ''

  try {
    const { valid } = await refVForm.value?.validate()
    if (!valid) {
      isSaving.value = false
      
      return
    }

    const formData = new FormData()

    formData.append('admin_student_id', String(studentId))
    formData.append('unit', String(form.unit))
    formData.append('academic_year', String(form.academic_year))
    formData.append('semester_label', String(form.semester_label))
    formData.append('order_number', String(form.order_number || 1))
    if (form.title) formData.append('title', String(form.title))
    if (form.notes) formData.append('notes', String(form.notes))

    if (fileToUpload) {
      formData.append('file', fileToUpload, fileToUpload.name)
    }

    if (props.mode === 'edit') {
      formData.append('_method', 'PUT')
      await $api(`/formal-reports/${form.id}`, {
        method: 'POST',
        body: formData,
      })
    } else {
      await $api('/formal-reports', {
        method: 'POST',
        body: formData,
      })
    }

    emit('saved')
    closeDialog()
  } catch (err) {
    console.error('Save report failed:', err)

    const errData = err?.data || err?.response?._data
    if (errData?.errors) {
      errorMessage.value = Object.values(errData.errors).flat().join('. ')
    } else if (errData?.message) {
      errorMessage.value = errData.message
    } else {
      errorMessage.value = err?.message || 'Gagal menyimpan dokumen rapor.'
    }
  } finally {
    isSaving.value = false
  }
}
</script>

<template>
  <VDialog
    :model-value="props.isDialogOpen"
    max-width="650"
    persistent
    @update:model-value="closeDialog"
  >
    <VCard :title="props.mode === 'edit' ? 'Edit Dokumen Rapor Formal' : 'Unggah Rapor Formal Baru'">
      <DialogCloseBtn @click="closeDialog" />

      <VForm
        ref="refVForm"
        @submit.prevent="onSubmit"
      >
        <VCardText>
          <VAlert
            v-if="errorMessage"
            type="error"
            variant="tonal"
            closable
            class="mb-4"
            @click:close="errorMessage = ''"
          >
            {{ errorMessage }}
          </VAlert>

          <VRow>
            <!-- Siswa -->
            <VCol cols="12">
              <AppAutocomplete
                v-model="form.admin_student_id"
                label="Pilih Siswa"
                placeholder="Cari nama atau NIS siswa..."
                :items="studentsList"
                :item-title="item => `${item.name} (${item.nis || 'No NIS'})`"
                item-value="id"
                :loading="loadingStudents"
                :rules="[v => !!v || 'Siswa wajib dipilih']"
                required
              />
            </VCol>

            <!-- Jenjang Unit -->
            <VCol
              cols="12"
              md="6"
            >
              <AppSelect
                v-model="form.unit"
                label="Jenjang Unit"
                :items="unitOptions"
                :rules="[v => !!v || 'Unit wajib dipilih']"
                required
              />
            </VCol>

            <!-- Tahun Ajaran -->
            <VCol
              cols="12"
              md="6"
            >
              <AppTextField
                v-model="form.academic_year"
                label="Tahun Ajaran"
                placeholder="contoh: 2024/2025"
                :rules="[v => !!v || 'Tahun ajaran wajib diisi']"
                required
              />
            </VCol>

            <!-- Label Semester -->
            <VCol
              cols="12"
              md="8"
            >
              <AppCombobox
                v-model="form.semester_label"
                label="Semester / Keterangan Berkas"
                placeholder="Pilih atau ketik, misal: Semester 1 / Semester 1-2"
                :items="semesterSuggestions"
                :rules="[v => !!v || 'Label semester wajib diisi']"
                required
              />
            </VCol>

            <!-- Nomor Urut -->
            <VCol
              cols="12"
              md="4"
            >
              <AppTextField
                v-model.number="form.order_number"
                label="Nomor Urut"
                type="number"
                min="1"
                persistent-hint
                :rules="[v => !!v || 'Nomor urut wajib diisi']"
                required
              />
            </VCol>

            <!-- Judul Dokumen (Opsional) -->
            <VCol cols="12">
              <AppTextField
                v-model="form.title"
                label="Judul Rapor (Opsional)"
                placeholder="contoh: Rapor Hasil Belajar Akhir Semester Ganjil"
              />
            </VCol>

            <!-- File PDF Input -->
            <VCol cols="12">
              <VFileInput
                v-model="form.file"
                label="Berkas Dokumen PDF"
                accept="application/pdf,.pdf"
                prepend-icon="tabler-file-type-pdf"
                :rules="props.mode === 'create' ? [v => (Array.isArray(v) ? v.length > 0 : !!v) || 'Berkas PDF wajib diunggah'] : []"
                show-size
                clearable
                :hint="props.mode === 'edit' ? `Berkas: ${props.reportData?.file_name || ''}` : 'Maksimal ukuran 25MB, format .pdf'"
                persistent-hint
              />
            </VCol>

            <!-- Catatan -->
            <VCol cols="12">
              <AppTextarea
                v-model="form.notes"
                label="Catatan Guru / Keterangan Tambahan"
                placeholder="Catatan perkembangan atau info terkait dokumen ini..."
                rows="2"
              />
            </VCol>
          </VRow>
        </VCardText>

        <VCardActions class="px-6 pb-6">
          <VSpacer />
          <VBtn
            variant="tonal"
            color="secondary"
            :disabled="isSaving"
            @click="closeDialog"
          >
            Batal
          </VBtn>
          <VBtn
            type="submit"
            color="primary"
            :loading="isSaving"
            :disabled="isSaving"
          >
            <VIcon
              start
              icon="tabler-upload"
            />
            {{ props.mode === 'edit' ? 'Perbarui Rapor' : 'Simpan & Unggah' }}
          </VBtn>
        </VCardActions>
      </VForm>
    </VCard>
  </VDialog>
</template>
