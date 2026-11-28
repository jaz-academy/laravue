<script setup>
import FormalReportDialog from '@/views/academy/assessment/FormalReportDialog.vue'
import StudentFormalReportView from '@/views/academy/assessment/StudentFormalReportView.vue'
import { computed, onMounted, ref, watch } from 'vue'

// Current user state
const userData = useCookie('userData')
const currentUser = computed(() => userData.value || {})

// Check if user is student vs teacher/admin
const isStudentUser = computed(() => {
  return !!currentUser.value?.admin_student_id && !(currentUser.value?.access || []).includes('Assessment') && (currentUser.value?.role || 0) === 0
})

// Teacher/Admin state
const reportsList = ref([])
const loadingTable = ref(false)
const searchQuery = ref('')
const selectedUnit = ref('ALL')
const selectedYear = ref(null)
const selectedStudent = ref(null)
const studentsList = ref([])

// Dialog state
const isFormDialogOpen = ref(false)
const formDialogMode = ref('create')
const selectedReport = ref(null)

// Delete Dialog
const isDeleteDialogOpen = ref(false)
const reportToDelete = ref(null)
const isDeleting = ref(false)

// Alert Feedback
const alertMessage = ref('')
const alertType = ref('success')
const isAlertVisible = ref(false)

const showAlert = (message, type = 'success') => {
  alertMessage.value = message
  alertType.value = type
  isAlertVisible.value = true
}

const unitTabs = [
  { title: 'Semua Unit', value: 'ALL', icon: 'tabler-layout-grid' },
  { title: 'SD', value: 'SD', icon: 'tabler-school' },
  { title: 'SLTP', value: 'SLTP', icon: 'tabler-building-fortress' },
  { title: 'SLTA', value: 'SLTA', icon: 'tabler-certificate' },
]

// Fetch Reports
const fetchReports = async () => {
  loadingTable.value = true
  try {
    let url = '/formal-reports?'
    if (selectedUnit.value !== 'ALL') url += `&unit=${selectedUnit.value}`
    if (selectedYear.value) url += `&academic_year=${selectedYear.value}`
    if (selectedStudent.value) {
      const sId = typeof selectedStudent.value === 'object' && selectedStudent.value !== null
        ? selectedStudent.value.id
        : selectedStudent.value

      if (sId) url += `&student_id=${sId}`
    }
    if (searchQuery.value) url += `&q=${encodeURIComponent(searchQuery.value)}`

    const res = await $api(url)

    reportsList.value = res.data || []
  } catch (err) {
    console.error('Failed to fetch reports:', err)
    showAlert('Gagal memuat data rapor formal', 'error')
  } finally {
    loadingTable.value = false
  }
}

const onReportSaved = () => {
  showAlert('Dokumen rapor berhasil disimpan!', 'success')
  fetchReports()
}

// Fetch Students for Filter
const fetchStudents = async () => {
  try {
    const res = await $api('/students')

    studentsList.value = res.data || []
  } catch (err) {
    console.error('Failed to load students:', err)
  }
}

// Available Academic Years for filter
const availableYears = computed(() => {
  const years = reportsList.value.map(r => r.academic_year).filter(Boolean)
  
  return [...new Set(years)]
})

// Unit Counts
const unitCounts = computed(() => {
  const counts = { ALL: reportsList.value.length, SD: 0, SLTP: 0, SLTA: 0 }

  reportsList.value.forEach(r => {
    if (counts[r.unit] !== undefined) counts[r.unit]++
  })
  
  return counts
})

// Format file size
const formatFileSize = bytes => {
  if (!bytes) return '-'
  const k = 1024
  const sizes = ['Bytes', 'KB', 'MB', 'GB']
  const i = Math.floor(Math.log(bytes) / Math.log(k))
  
  return parseFloat((bytes / Math.pow(k, i)).toFixed(1)) + ' ' + sizes[i]
}

const getUnitColor = unit => {
  switch (unit) {
  case 'SD': return 'error'
  case 'SLTP': return 'info'
  case 'SLTA': return 'primary'
  default: return 'secondary'
  }
}

// Dialog Handlers
const openCreateDialog = () => {
  formDialogMode.value = 'create'
  selectedReport.value = null
  isFormDialogOpen.value = true
}

const openEditDialog = report => {
  formDialogMode.value = 'edit'
  selectedReport.value = { ...report }
  isFormDialogOpen.value = true
}

const openDeleteDialog = report => {
  reportToDelete.value = report
  isDeleteDialogOpen.value = true
}

const confirmDelete = async () => {
  if (!reportToDelete.value) return
  isDeleting.value = true
  try {
    await $api(`/formal-reports/${reportToDelete.value.id}`, { method: 'DELETE' })
    showAlert('Dokumen rapor berhasil dihapus.')
    isDeleteDialogOpen.value = false
    fetchReports()
  } catch (err) {
    console.error('Delete report error:', err)
    showAlert(err?.data?.message || 'Gagal menghapus dokumen rapor', 'error')
  } finally {
    isDeleting.value = false
  }
}

// Open merged PDF directly for selected student & unit
const openMergedPdf = (studentId, unit) => {
  window.open(`/api/formal-reports/stream/${studentId}/${unit}`, '_blank')
}

watch([selectedUnit, selectedYear, selectedStudent], () => {
  fetchReports()
})

onMounted(() => {
  if (!isStudentUser.value) {
    fetchReports()
    fetchStudents()
  }
})
</script>

<template>
  <!-- IF USER IS STUDENT: Render Student View -->
  <div v-if="isStudentUser">
    <StudentFormalReportView :student-id="currentUser.admin_student_id" />
  </div>

  <!-- IF TEACHER/ADMIN: Render Management UI -->
  <div v-else>
    <!-- Alert Notification -->
    <VSnackbar
      v-model="isAlertVisible"
      :color="alertType"
      location="top end"
      :timeout="3000"
    >
      {{ alertMessage }}
    </VSnackbar>

    <!-- Page Header -->
    <VRow class="mb-4 align-center">
      <VCol
        cols="12"
        md="8"
      >
        <h4 class="text-h4 font-weight-bold d-flex align-center gap-2">
          <VIcon
            icon="tabler-files"
            color="primary"
          />
          <div class="d-flex flex-column ml-2">
            Manajemen Rapor Formal
            <p class="text-body-1 text-medium-emphasis mb-0">
              Unggah dan kelola dokumen fisik rapor (PDF).
            </p>
          </div>
        </h4>
      </VCol>
      <VCol
        cols="12"
        md="4"
        class="text-md-end"
      >
        <VBtn
          color="primary"
          prepend-icon="tabler-upload"
          @click="openCreateDialog"
        >
          Unggah Rapor Baru
        </VBtn>
      </VCol>
    </VRow>

    <!-- Unit Filter Tabs & Search Card -->
    <VCard class="mb-6">
      <VCardText class="pb-2">
        <VTabs
          v-model="selectedUnit"
          color="primary"
          density="comfortable"
        >
          <VTab
            v-for="tab in unitTabs"
            :key="tab.value"
            :value="tab.value"
            class="text-body-1 font-weight-medium"
          >
            <VIcon
              start
              :icon="tab.icon"
            />
            {{ tab.title }}
            <VChip
              v-if="unitCounts[tab.value]"
              size="x-small"
              class="ms-2"
              :color="tab.value === 'ALL' ? 'secondary' : getUnitColor(tab.value)"
            >
              {{ unitCounts[tab.value] }}
            </VChip>
          </VTab>
        </VTabs>
      </VCardText>

      <VDivider />

      <VCardText>
        <VRow>
          <!-- Search Input -->
          <VCol
            cols="12"
            md="5"
          >
            <AppTextField
              v-model="searchQuery"
              placeholder="Cari nama siswa, NIS, atau semester..."
              prepend-inner-icon="tabler-search"
              clearable
              @keydown.enter="fetchReports"
              @click:clear="fetchReports"
            />
          </VCol>

          <!-- Filter Siswa -->
          <VCol
            cols="12"
            sm="6"
            md="4"
          >
            <AppAutocomplete
              v-model="selectedStudent"
              placeholder="Filter menurut siswa..."
              :items="studentsList"
              :item-title="item => `${item.name} (${item.nis || '-'})`"
              item-value="id"
              clearable
            />
          </VCol>

          <!-- Filter Tahun Ajaran -->
          <VCol
            cols="12"
            sm="6"
            md="3"
          >
            <AppSelect
              v-model="selectedYear"
              placeholder="Filter tahun ajaran..."
              :items="availableYears"
              clearable
            />
          </VCol>
        </VRow>
      </VCardText>

      <!-- Data Table -->
      <VDivider />

      <VTable
        hover
        class="text-no-wrap"
      >
        <thead>
          <tr>
            <th class="text-uppercase">
              Siswa
            </th>
            <th class="text-uppercase text-center">
              Unit
            </th>
            <th class="text-uppercase">
              Tahun & Semester
            </th>
            <th class="text-uppercase text-center">
              Urutan
            </th>
            <th class="text-uppercase">
              Tanggal Unggah
            </th>
            <th class="text-uppercase text-center">
              Aksi
            </th>
          </tr>
        </thead>

        <tbody>
          <tr v-if="loadingTable">
            <td
              colspan="7"
              class="text-center py-8"
            >
              <VProgressCircular
                indeterminate
                color="primary"
                class="me-2"
              />
              Memuat data rapor formal...
            </td>
          </tr>

          <tr v-else-if="reportsList.length === 0">
            <td
              colspan="7"
              class="text-center py-8 text-medium-emphasis"
            >
              <VIcon
                icon="tabler-file-off"
                size="40"
                class="d-block mx-auto mb-2 opacity-50"
              />
              Tidak ada data dokumen rapor formal yang sesuai.
            </td>
          </tr>

          <tr
            v-for="item in reportsList"
            v-else
            :key="item.id"
          >
            <!-- Siswa -->
            <td>
              <div class="d-flex align-center">
                <VAvatar
                  size="36"
                  class="me-3"
                  :color="getUnitColor(item.unit)"
                  variant="tonal"
                >
                  <VImg
                    v-if="item.admin_student?.image"
                    :src="`/storage/${item.admin_student.image}`"
                  />
                  <span
                    v-else
                    class="text-sm font-weight-bold"
                  >
                    {{ item.admin_student?.name?.charAt(0) || 'S' }}
                  </span>
                </VAvatar>
                <div>
                  <h6 class="text-h6 font-weight-bold mb-0">
                    {{ item.admin_student?.name || 'Siswa #' + item.admin_student_id }}
                  </h6>
                  <span class="text-xs text-medium-emphasis">NIS: {{ item.admin_student?.nis || '-' }}</span>
                </div>
              </div>
            </td>

            <!-- Unit -->
            <td class="text-center">
              <VChip
                :color="getUnitColor(item.unit)"
                size="small"
                variant="tonal"
                class="font-weight-bold"
              >
                {{ item.unit }}
              </VChip>
            </td>

            <!-- Tahun & Semester -->
            <td>
              <div class="font-weight-medium">
                {{ item.semester_label }}
              </div>
              <span class="text-xs text-medium-emphasis">TA: {{ item.academic_year }}</span>
              <div
                v-if="item.title"
                class="text-caption text-primary"
              >
                {{ item.title }}
              </div>
            </td>

            <!-- Nomor Urut -->
            <td class="text-center">
              <VChip
                size="x-small"
                variant="outlined"
              >
                #{{ item.order_number }}
              </VChip>
            </td>

            <!-- Tanggal Unggah -->
            <td>
              <span class="text-body-2">{{ new Date(item.created_at).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) }}</span>
              <div class="text-xs text-medium-emphasis">
                oleh {{ item.creator?.name || 'Admin' }}
              </div>
            </td>

            <!-- Aksi -->
            <td class="text-center">
              <div class="d-flex justify-center gap-1">
                <!-- Preview Individual File -->
                <VBtn
                  v-if="item.file_url"
                  icon
                  variant="text"
                  size="small"
                  color="primary"
                  :href="item.file_url"
                  target="_blank"
                  title="Lihat Berkas PDF"
                >
                  <VIcon icon="tabler-eye" />
                </VBtn>

                <!-- Preview Merged Unit PDF -->
                <VBtn
                  icon
                  variant="text"
                  size="small"
                  color="success"
                  title="Buka PDF Gabungan Unit Ini"
                  @click="openMergedPdf(item.admin_student_id, item.unit)"
                >
                  <VIcon icon="tabler-layers-intersect" />
                </VBtn>

                <!-- Edit Metadata -->
                <VBtn
                  icon
                  variant="text"
                  size="small"
                  color="secondary"
                  title="Edit Rapor"
                  @click="openEditDialog(item)"
                >
                  <VIcon icon="tabler-edit" />
                </VBtn>

                <!-- Delete -->
                <VBtn
                  icon
                  variant="text"
                  size="small"
                  color="error"
                  title="Hapus Rapor"
                  @click="openDeleteDialog(item)"
                >
                  <VIcon icon="tabler-trash" />
                </VBtn>
              </div>
            </td>
          </tr>
        </tbody>
      </VTable>
    </VCard>

    <!-- Upload & Edit Dialog -->
    <FormalReportDialog
      v-model:is-dialog-open="isFormDialogOpen"
      :mode="formDialogMode"
      :report-data="selectedReport"
      @saved="onReportSaved"
    />

    <!-- Delete Confirmation Dialog -->
    <VDialog
      v-model="isDeleteDialogOpen"
      max-width="450"
    >
      <VCard title="Konfirmasi Hapus Rapor">
        <DialogCloseBtn @click="isDeleteDialogOpen = false" />
        <VCardText>
          Apakah Anda yakin ingin menghapus berkas rapor <strong>{{ reportToDelete?.file_name }}</strong> untuk siswa <strong>{{ reportToDelete?.admin_student?.name }}</strong>?
          <p class="text-xs text-error mt-2 mb-0">
            Tindakan ini tidak dapat dibatalkan dan file fisik akan dihapus permanen.
          </p>
        </VCardText>
        <VCardActions class="px-6 pb-6">
          <VSpacer />
          <VBtn
            variant="tonal"
            color="secondary"
            :disabled="isDeleting"
            @click="isDeleteDialogOpen = false"
          >
            Batal
          </VBtn>
          <VBtn
            color="error"
            :loading="isDeleting"
            @click="confirmDelete"
          >
            Hapus Berkas
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>

<style scoped>
.hover-underline:hover {
  text-decoration: underline !important;
}
</style>
