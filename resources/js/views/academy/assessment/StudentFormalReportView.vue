<script setup>
import { onMounted, ref } from 'vue'

const props = defineProps({
  studentId: { type: [Number, String], required: true },
})

const loading = ref(false)
const summaryData = ref(null)
const expandedPanels = ref(['SD', 'SLTP', 'SLTA'])

const fetchSummary = async () => {
  if (!props.studentId) return
  loading.value = true
  try {
    const res = await $api(`/formal-reports-student/${props.studentId}`)

    summaryData.value = res
  } catch (err) {
    console.error('Failed to fetch student formal report summary:', err)
  } finally {
    loading.value = false
  }
}

const openMergedPdf = unitCode => {
  const url = `/api/formal-reports/stream/${props.studentId}/${unitCode}`

  window.open(url, '_blank')
}

const openIndividualPdf = fileUrl => {
  if (fileUrl) {
    window.open(fileUrl, '_blank')
  }
}

const formatFileSize = bytes => {
  if (!bytes) return '-'
  const k = 1024
  const sizes = ['Bytes', 'KB', 'MB', 'GB']
  const i = Math.floor(Math.log(bytes) / Math.log(k))
  
  return parseFloat((bytes / Math.pow(k, i)).toFixed(1)) + ' ' + sizes[i]
}

const getUnitTheme = code => {
  switch (code) {
  case 'SD':
    return {
      color: 'error',
      gradient: 'linear-gradient(135deg, rgba(234, 84, 85, 0.15) 0%, rgba(234, 84, 85, 0.05) 100%)',
      border: '1px solid rgba(234, 84, 85, 0.25)',
      icon: 'tabler-school',
    }
  case 'SLTP':
    return {
      color: 'info',
      gradient: 'linear-gradient(135deg, rgba(0, 207, 232, 0.15) 0%, rgba(0, 207, 232, 0.05) 100%)',
      border: '1px solid rgba(0, 207, 232, 0.25)',
      icon: 'tabler-building-fortress',
    }
  case 'SLTA':
    return {
      color: 'primary',
      gradient: 'linear-gradient(135deg, rgba(115, 103, 240, 0.15) 0%, rgba(115, 103, 240, 0.05) 100%)',
      border: '1px solid rgba(115, 103, 240, 0.25)',
      icon: 'tabler-certificate',
    }
  default:
    return {
      color: 'secondary',
      gradient: '',
      border: '',
      icon: 'tabler-file',
    }
  }
}

onMounted(() => {
  fetchSummary()
})
</script>

<template>
  <div>
    <!-- Loading State -->
    <div
      v-if="loading"
      class="text-center py-16"
    >
      <VProgressCircular
        indeterminate
        color="primary"
        size="48"
        class="mb-4"
      />
      <h6 class="text-h6 text-medium-emphasis">
        Memuat dokumen rapor formal...
      </h6>
    </div>

    <div v-else-if="summaryData">
      <!-- Profile & Header Banner -->
      <VCard class="mb-6 bg-surface">
        <VCardText class="d-flex flex-wrap align-center justify-space-between gap-4">
          <div class="d-flex align-center gap-4">
            <VAvatar
              size="64"
              color="primary"
              variant="tonal"
            >
              <VImg
                v-if="summaryData.student?.image"
                :src="`/storage/${summaryData.student.image}`"
              />
              <span
                v-else
                class="text-h4 font-weight-bold"
              >
                {{ summaryData.student?.name?.charAt(0) || 'S' }}
              </span>
            </VAvatar>
            <div>
              <h4 class="text-h4 font-weight-bold mb-1">
                {{ summaryData.student?.name }}
              </h4>
              <div class="d-flex flex-wrap align-center gap-3 text-body-2 text-medium-emphasis">
                <span><strong>NIS:</strong> {{ summaryData.student?.nis || '-' }}</span>
                <span>•</span>
                <span><strong>Dokumen:</strong> {{ summaryData.total }} Berkas</span>
              </div>
            </div>
          </div>

          <VChip
            color="success"
            variant="tonal"
            size="large"
            prepend-icon="tabler-shield-check"
          >
            Arsip E-Rapor Resmi
          </VChip>
        </VCardText>
      </VCard>

      <!-- Unit Cards Grid (SD, SLTP, SLTA) -->
      <VRow>
        <VCol
          v-for="(unit, code) in summaryData.units"
          :key="code"
          cols="12"
          md="4"
        >
          <VCard
            class="h-100 d-flex flex-column transition-elevation"
            :style="getUnitTheme(code).border"
          >
            <!-- Unit Card Header / Banner -->
            <div
              class="pa-6 text-center position-relative"
              :style="{ background: getUnitTheme(code).gradient }"
            >
              <VAvatar
                size="56"
                :color="getUnitTheme(code).color"
                variant="elevated"
                class="mb-3 elevation-2"
              >
                <VIcon
                  :icon="getUnitTheme(code).icon"
                  size="32"
                  color="white"
                />
              </VAvatar>

              <h5 class="text-h5 font-weight-bold mb-1">
                {{ unit.name }}
              </h5>
              <div class="text-caption text-medium-emphasis mb-3">
                {{ unit.level_label }}
              </div>

              <!-- Status Badge -->
              <VChip
                v-if="unit.has_reports"
                :color="getUnitTheme(code).color"
                size="small"
                variant="tonal"
                class="font-weight-medium"
              >
                <VIcon
                  start
                  icon="tabler-files"
                  size="14"
                />
                {{ unit.count }} Dokumen Tersedia
              </VChip>
              <VChip
                v-else
                color="secondary"
                size="small"
                variant="tonal"
              >
                Belum Ada Dokumen
              </VChip>
            </div>

            <VDivider />

            <!-- Card Body / Action -->
            <VCardText class="flex-grow-1 d-flex flex-column justify-space-between pt-5">
              <!-- Info Box -->
              <div>
                <p class="text-body-2 text-medium-emphasis mb-4 text-center">
                  Dokumen rapor resmi dari seluruh semester pada jenjang {{ code }}.
                </p>

                <!-- Primary CTA: Merge All PDF Button -->
                <VBtn
                  block
                  size="large"
                  :color="getUnitTheme(code).color"
                  :disabled="!unit.has_reports"
                  class="mb-4 text-none font-weight-bold"
                  @click="openMergedPdf(code)"
                >
                  <VIcon
                    start
                    icon="tabler-external-link"
                  />
                  Buka Rapor (1 PDF)
                </VBtn>

                <p
                  v-if="unit.has_reports"
                  class="text-xs text-center text-medium-emphasis mb-4"
                >
                  *Otomatis menggabungkan seluruh semester menjadi 1 dokumen PDF utuh di tab baru.
                </p>
              </div>

              <!-- Accordion / Rincian Per Semester -->
              <div v-if="unit.has_reports">
                <VDivider class="mb-4" />
                <h6 class="text-subtitle-2 font-weight-bold mb-3 d-flex align-center gap-2">
                  <VIcon
                    icon="tabler-list-details"
                    size="18"
                    :color="getUnitTheme(code).color"
                  />
                  Rincian Semester Individual:
                </h6>

                <VList
                  density="compact"
                  class="pa-0 rounded border"
                >
                  <template
                    v-for="(item, idx) in unit.reports"
                    :key="item.id"
                  >
                    <VListItem class="py-2">
                      <template #prepend>
                        <VIcon
                          icon="tabler-file-type-pdf"
                          color="error"
                          class="me-2"
                        />
                      </template>

                      <VListItemTitle class="font-weight-medium text-body-2">
                        {{ item.semester_label }}
                      </VListItemTitle>

                      <VListItemSubtitle class="text-xs">
                        TA: {{ item.academic_year }} • {{ formatFileSize(item.file_size) }}
                      </VListItemSubtitle>

                      <template #append>
                        <VBtn
                          icon
                          variant="tonal"
                          size="x-small"
                          :color="getUnitTheme(code).color"
                          title="Buka Berkas Semester Ini"
                          @click="openIndividualPdf(item.file_url)"
                        >
                          <VIcon
                            icon="tabler-eye"
                            size="16"
                          />
                        </VBtn>
                      </template>
                    </VListItem>
                    <VDivider
                      v-if="idx < unit.reports.length - 1"
                      :key="'div-' + item.id"
                    />
                  </template>
                </VList>
              </div>
            </VCardText>
          </VCard>
        </VCol>
      </VRow>
    </div>
  </div>
</template>

<style scoped>
.transition-elevation {
  transition: all 0.25s ease-in-out;
}

.transition-elevation:hover {
  box-shadow: 0 8px 24px rgba(0, 0, 0, 12%) !important;
  transform: translateY(-4px);
}
</style>
