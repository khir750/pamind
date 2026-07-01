package com.pamind.games;

import java.util.*;

/**
 * GameLogic.java — Core validation logic for "The Bill Architect"
 * Pengajian Am Semester 1 — Legislative Process Game
 *
 * This Java class handles:
 * - Defining the correct stage sequence
 * - Validating student arrangements
 * - Generating constructivist feedback messages
 * - Tracking score based on attempts
 */
public class GameLogic {

    // ── Correct sequence (1–8) ────────────────────────────────────────
    public static final List<String> CORRECT_SEQUENCE = Arrays.asList(
        "Jabatan Peguam Negara",    // 1 — Attorney General drafts
        "Bacaan Pertama",           // 2 — First Reading
        "Bacaan Kedua",             // 3 — Second Reading
        "Peringkat Jawatankuasa",   // 4 — Committee Stage
        "Bacaan Ketiga",            // 5 — Third Reading
        "Dewan Negara",             // 6 — Senate approval
        "Perkenan Diraja",          // 7 — Royal Assent
        "Warta Kerajaan"            // 8 — Gazette publication
    );

    // ── Constructivist feedback per wrong stage ───────────────────────
    private static final Map<String, String> FEEDBACK = new HashMap<>() {{
        put("Jabatan Peguam Negara",
            "Rang undang-undang perlu draf dahulu oleh Jabatan Peguam Negara! " +
            "The Attorney General's Chambers must draft the bill before it enters Parliament.");

        put("Bacaan Pertama",
            "Bacaan Pertama adalah pengenalan rasmi — ia mesti berlaku selepas rang " +
            "undang-undang digubal, sebelum sebarang perbahasan!");

        put("Bacaan Kedua",
            "Prinsip-prinsip rang undang-undang mesti diperdebatkan dalam Bacaan Kedua " +
            "sebelum jawatankuasa dapat menyemaknya secara terperinci.");

        put("Peringkat Jawatankuasa",
            "Jawatankuasa tidak boleh menyemak klausa sebelum prinsip rang undang-undang " +
            "dibincangkan dalam Bacaan Kedua!");

        put("Bacaan Ketiga",
            "Bacaan Ketiga (undian akhir Dewan Rakyat) mesti berlaku selepas Peringkat " +
            "Jawatankuasa selesai meminda rang undang-undang.");

        put("Dewan Negara",
            "Rang undang-undang hanya boleh dihantar ke Dewan Negara selepas ia diluluskan " +
            "oleh Dewan Rakyat dalam Bacaan Ketiga!");

        put("Perkenan Diraja",
            "Yang di-Pertuan Agong tidak boleh memperkenan rang undang-undang yang belum " +
            "diluluskan oleh kedua-dua Dewan — Dewan Rakyat dan Dewan Negara!");

        put("Warta Kerajaan",
            "Warta Kerajaan adalah langkah terakhir. Undang-undang hanya boleh diwartakan " +
            "selepas mendapat Perkenan Diraja daripada Yang di-Pertuan Agong.");
    }};

    // ── Validate student arrangement ──────────────────────────────────
    /**
     * Validates a student's stage arrangement against the correct sequence.
     *
     * @param studentOrder  List of stage names provided by the student
     * @return              ValidationResult with correct flag, wrong index, and feedback
     */
    public ValidationResult validate(List<String> studentOrder) {
        if (studentOrder == null || studentOrder.size() != CORRECT_SEQUENCE.size()) {
            return new ValidationResult(false, -1,
                "Sila lengkapkan semua 8 peringkat sebelum semak! (Please fill all 8 stages.)");
        }

        for (int i = 0; i < CORRECT_SEQUENCE.size(); i++) {
            String expected = CORRECT_SEQUENCE.get(i);
            String provided = studentOrder.get(i);

            if (!expected.equals(provided)) {
                String feedback = FEEDBACK.getOrDefault(provided,
                    "\"" + provided + "\" bukan di kedudukan yang betul. " +
                    "Fikirkan apakah yang perlu berlaku sebelum peringkat ini.");
                return new ValidationResult(false, i, feedback);
            }
        }

        return new ValidationResult(true, -1, "Tahniah! Undang-undang berjaya digubal! 🏆");
    }

    // ── Score calculator ──────────────────────────────────────────────
    /**
     * Calculates score based on number of attempts.
     * First attempt: 100, each wrong attempt deducts 12 points, min 10.
     */
    public int calculateScore(int attempts) {
        return Math.max(10, 100 - (attempts - 1) * 12);
    }

    // ── Inner result class ────────────────────────────────────────────
    public static class ValidationResult {
        public final boolean correct;
        public final int     wrongIndex;   // 0-based index of first wrong slot (-1 if correct)
        public final String  feedback;

        public ValidationResult(boolean correct, int wrongIndex, String feedback) {
            this.correct    = correct;
            this.wrongIndex = wrongIndex;
            this.feedback   = feedback;
        }

        @Override
        public String toString() {
            return String.format("ValidationResult{correct=%s, wrongIndex=%d, feedback='%s'}",
                correct, wrongIndex, feedback);
        }
    }

    // ── Main (for standalone testing) ─────────────────────────────────
    public static void main(String[] args) {
        GameLogic logic = new GameLogic();

        // Test 1: Correct order
        System.out.println("=== Test 1: Correct Order ===");
        ValidationResult r1 = logic.validate(CORRECT_SEQUENCE);
        System.out.println(r1);
        System.out.println("Score: " + logic.calculateScore(1));

        // Test 2: Wrong order (Perkenan Diraja placed first)
        System.out.println("\n=== Test 2: Wrong Order ===");
        List<String> wrong = new ArrayList<>(CORRECT_SEQUENCE);
        Collections.swap(wrong, 0, 6);
        ValidationResult r2 = logic.validate(wrong);
        System.out.println(r2);

        // Test 3: Partially filled (7 items)
        System.out.println("\n=== Test 3: Incomplete ===");
        List<String> incomplete = CORRECT_SEQUENCE.subList(0, 7);
        ValidationResult r3 = logic.validate(incomplete);
        System.out.println(r3);
    }
}
