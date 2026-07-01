package com.pamind.games;

import java.util.*;

/**
 * GameLogic.java — Constitution Defender
 * Validates Article ↔ Institution matches, scores, and generates constructivist feedback.
 */
public class GameLogic {

    /** Correct Article → Institution mappings */
    public static final Map<String, String> CORRECT_MATCHES = Map.of(
        "Perkara 32",  "Yang di-Pertuan Agong",
        "Perkara 44",  "Parlimen",
        "Perkara 39",  "Eksekutif / Kabinet",
        "Perkara 121", "Kehakiman",
        "Perkara 38",  "Majlis Raja-Raja",
        "Perkara 4",   "Perlembagaan"
    );

    /** Constructivist feedback for wrong matches */
    private static final Map<String, String> FEEDBACK = Map.of(
        "Perkara 32",  "Perkara 32 menetapkan Yang di-Pertuan Agong sebagai Ketua Utama Negara — bukan institusi lain.",
        "Perkara 44",  "Perkara 44 berkaitan Parlimen sebagai badan perundangan. Bukan eksekutif atau kehakiman!",
        "Perkara 39",  "Perkara 39 menetapkan kuasa eksekutif dijalankan oleh Kabinet, bukan Parlimen.",
        "Perkara 121", "Perkara 121 berkaitan Mahkamah Tinggi — institusi kehakiman yang bebas.",
        "Perkara 38",  "Perkara 38 merujuk Majlis Raja-Raja, bukan Parlimen atau Kabinet.",
        "Perkara 4",   "Perkara 4 menyatakan Perlembagaan mengikat SEMUA institusi — ia bukan milik satu sahaja."
    );

    /** Validate a single drag-drop attempt */
    public MatchResult validate(String article, String institution) {
        String correct = CORRECT_MATCHES.get(article);
        if (correct == null)
            return new MatchResult(false, "Article tidak dikenali: " + article);
        if (correct.equals(institution))
            return new MatchResult(true, "Betul! " + article + " → " + institution);
        return new MatchResult(false, FEEDBACK.getOrDefault(article,
            article + " bukan di " + institution + ". Cuba semula."));
    }

    /** Score = 100 − 8 per wrong attempt, min 10 */
    public int score(int wrongAttempts) {
        return Math.max(10, 100 - wrongAttempts * 8);
    }

    public static class MatchResult {
        public final boolean correct;
        public final String  feedback;
        MatchResult(boolean c, String f) { correct=c; feedback=f; }
        @Override public String toString() {
            return (correct?"✅ ":"❌ ") + feedback;
        }
    }

    public static void main(String[] args) {
        GameLogic g = new GameLogic();
        System.out.println(g.validate("Perkara 44", "Parlimen"));       // correct
        System.out.println(g.validate("Perkara 4",  "Parlimen"));       // wrong
        System.out.println(g.validate("Perkara 121","Kehakiman"));      // correct
        System.out.println("Score (2 wrong): " + g.score(2));
    }
}
