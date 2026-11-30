/* Diagnostic only: count getenv calls in a single-threaded benchmark.
 * clang -dynamiclib -O2 profile_getenv_macos.c -o /tmp/vslim-getenv.dylib
 * DYLD_INSERT_LIBRARIES=/tmp/vslim-getenv.dylib php ...
 * This replaces getenv with a direct environment scan: it is not thread-safe
 * against environment mutation and must not be used in production. It prints
 * counts only, never environment names or values. Do not use its timings. */
#include <crt_externs.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>

static unsigned long total, flag_count, file_count, other;

static char *count_getenv(const char *name) {
  size_t len = strlen(name);
  char **entry = *_NSGetEnviron();
  ++total;
  if (strcmp(name, "VSLIM_CLI_DEBUG") == 0) ++flag_count;
  else if (strcmp(name, "VSLIM_CLI_DEBUG_FILE") == 0) ++file_count;
  else ++other;
  if (entry != NULL) {
    for (; *entry != NULL; ++entry) {
      if (strncmp(*entry, name, len) == 0 && (*entry)[len] == '=')
        return *entry + len + 1;
    }
  }
  return NULL;
}

__attribute__((used)) static struct {
  const void *replacement;
  const void *replacee;
} interpose[] __attribute__((section("__DATA,__interpose"))) = {
  {(const void *)count_getenv, (const void *)getenv}
};

__attribute__((destructor)) static void report_counts(void) {
  fprintf(stderr, "GETENV_COUNTS total=%lu debug_flag=%lu debug_file=%lu other=%lu\n",
          total, flag_count, file_count, other);
}
