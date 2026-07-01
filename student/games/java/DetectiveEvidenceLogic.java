package com.pamind.games;

import java.util.*;

/**
 * GameLogic.java — The Detective's Evidence
 * Classifies 10 evidence cards as Primary or Secondary sources.
 * Validates student answers and provides constructivist feedback.
 */
public class GameLogic {

    public enum SourceType { PRIMARY, SECONDARY }

    /** Evidence item definition */
    public static class Evidence {
        public final String id, name, malayName;
        public final SourceType type;
        public final String feedback;
        Evidence(String id,String name,String malay,SourceType t,String fb){
            this.id=id; this.name=name; this.malayName=malay; this.type=t; this.feedback=fb;
        }
    }

    /** All 10 evidence cards */
    public static final List<Evidence> ALL = List.of(
        new Evidence("e1","Ancient Artifact","Artifak Purba",SourceType.PRIMARY,
            "An artifact is a physical object from the period — direct, first-hand primary evidence."),
        new Evidence("e2","Diary Entry","Catatan Diari",SourceType.PRIMARY,
            "A diary is written by someone experiencing events directly — a first-hand primary source."),
        new Evidence("e3","Government Record","Rekod Kerajaan",SourceType.PRIMARY,
            "Official records produced during events (census, treaties) are primary sources."),
        new Evidence("e4","Photograph","Gambar/Foto Asal",SourceType.PRIMARY,
            "A photograph taken at the time is a direct visual record — primary source."),
        new Evidence("e5","Oral Testimony","Keterangan Lisan",SourceType.PRIMARY,
            "First-hand eyewitness accounts are primary sources."),
        new Evidence("e6","Textbook","Buku Teks",SourceType.SECONDARY,
            "Textbooks summarise events written after they occurred — secondary source."),
        new Evidence("e7","Documentary Film","Filem Dokumentari",SourceType.SECONDARY,
            "Documentaries interpret events after the fact — secondary source."),
        new Evidence("e8","Academic Journal","Jurnal Akademik",SourceType.SECONDARY,
            "Academic articles analyse historical events after they occur — secondary."),
        new Evidence("e9","Newspaper Article","Artikel Akhbar (Analisis)",SourceType.SECONDARY,
            "Analytical newspaper articles written after events are secondary sources."),
        new Evidence("e10","Website Summary","Ringkasan Laman Web",SourceType.SECONDARY,
            "Website summaries use other sources as reference — secondary source.")
    );

    /** Validate one classification attempt */
    public ClassifyResult classify(String evidenceId, SourceType studentAnswer) {
        Evidence ev = ALL.stream().filter(e->e.id.equals(evidenceId)).findFirst().orElse(null);
        if (ev == null) return new ClassifyResult(false, "Unknown evidence: " + evidenceId);
        if (ev.type == studentAnswer)
            return new ClassifyResult(true, "Betul! " + ev.name + " is a " + ev.type + " source. " + ev.feedback);
        return new ClassifyResult(false, "Tidak Tepat! " + ev.name + " is NOT " + studentAnswer + ". " + ev.feedback);
    }

    /** Score = 100 − 7 per wrong attempt, min 10 */
    public int score(int wrongAttempts) { return Math.max(10, 100 - wrongAttempts * 7); }

    public static class ClassifyResult {
        public final boolean correct;
        public final String  feedback;
        ClassifyResult(boolean c, String f) { correct=c; feedback=f; }
        @Override public String toString() { return (correct?"✅ ":"❌ ") + feedback; }
    }

    public static void main(String[] args) {
        GameLogic g = new GameLogic();
        System.out.println(g.classify("e1", SourceType.PRIMARY));    // correct
        System.out.println(g.classify("e6", SourceType.PRIMARY));    // wrong
        System.out.println(g.classify("e9", SourceType.SECONDARY));  // correct
        System.out.println("Score (3 wrong): " + g.score(3));
    }
}
