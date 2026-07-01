package com.pamind.games;

import com.google.gson.Gson;
import com.google.gson.JsonArray;
import com.google.gson.JsonObject;

import javax.servlet.ServletException;
import javax.servlet.annotation.WebServlet;
import javax.servlet.http.HttpServlet;
import javax.servlet.http.HttpServletRequest;
import javax.servlet.http.HttpServletResponse;
import java.io.BufferedReader;
import java.io.IOException;
import java.io.PrintWriter;
import java.util.ArrayList;
import java.util.List;

/**
 * GameController.java — Java Servlet backend for "The Bill Architect"
 *
 * Exposes a REST-like endpoint: POST /api/bill-architect
 *
 * REQUEST JSON:
 * {
 *   "studentId": 42,
 *   "stages": ["Jabatan Peguam Negara", "Bacaan Pertama", ...],
 *   "attempts": 2
 * }
 *
 * RESPONSE JSON (correct):
 * { "correct": true, "score": 100, "message": "Tahniah! 🏆", "wrongIndex": -1 }
 *
 * RESPONSE JSON (wrong):
 * { "correct": false, "score": 0, "message": "Feedback...", "wrongIndex": 2 }
 *
 * HOW TO DEPLOY:
 * 1. Add to a Java web project (Maven/Gradle with servlet-api & gson dependencies)
 * 2. Deploy WAR to Apache Tomcat (runs alongside XAMPP on a different port, e.g. 8080)
 * 3. Configure script.js to call http://localhost:8080/pamind/api/bill-architect
 * 4. Enable CORS in doPost() if frontend is on a different origin
 *
 * ALTERNATIVE (no Java backend needed):
 * The HTML/PHP game in bill_architect.php is fully self-contained.
 * Use this servlet ONLY if you want server-side score validation.
 */
@WebServlet("/api/bill-architect")
public class GameController extends HttpServlet {

    private final GameLogic gameLogic = new GameLogic();
    private final Gson gson = new Gson();

    // ── Handle preflight CORS ─────────────────────────────────────────
    @Override
    protected void doOptions(HttpServletRequest req, HttpServletResponse res)
            throws ServletException, IOException {
        setCorsHeaders(res);
        res.setStatus(HttpServletResponse.SC_OK);
    }

    // ── POST /api/bill-architect ──────────────────────────────────────
    @Override
    protected void doPost(HttpServletRequest req, HttpServletResponse res)
            throws ServletException, IOException {

        setCorsHeaders(res);
        res.setContentType("application/json");
        res.setCharacterEncoding("UTF-8");

        PrintWriter out = res.getWriter();

        try {
            // Read request body
            BufferedReader reader = req.getReader();
            StringBuilder sb = new StringBuilder();
            String line;
            while ((line = reader.readLine()) != null) sb.append(line);
            String body = sb.toString();

            // Parse JSON
            JsonObject json     = gson.fromJson(body, JsonObject.class);
            int studentId       = json.has("studentId") ? json.get("studentId").getAsInt() : 0;
            int attempts        = json.has("attempts")  ? json.get("attempts").getAsInt()  : 1;
            JsonArray stagesArr = json.getAsJsonArray("stages");

            List<String> stages = new ArrayList<>();
            for (int i = 0; i < stagesArr.size(); i++) {
                stages.add(stagesArr.get(i).getAsString());
            }

            // Validate
            GameLogic.ValidationResult result = gameLogic.validate(stages);

            // Build response
            JsonObject response = new JsonObject();
            response.addProperty("correct",    result.correct);
            response.addProperty("wrongIndex", result.wrongIndex);
            response.addProperty("message",    result.feedback);
            response.addProperty("attempts",   attempts);

            if (result.correct) {
                int score = gameLogic.calculateScore(attempts);
                response.addProperty("score", score);
                // In a real app: persist score to DB here using studentId
                logActivity(studentId, score);
            } else {
                response.addProperty("score", 0);
            }

            out.print(gson.toJson(response));

        } catch (Exception e) {
            res.setStatus(HttpServletResponse.SC_BAD_REQUEST);
            JsonObject err = new JsonObject();
            err.addProperty("error", "Invalid request: " + e.getMessage());
            out.print(gson.toJson(err));
        }
    }

    // ── Helper: CORS headers ──────────────────────────────────────────
    private void setCorsHeaders(HttpServletResponse res) {
        res.setHeader("Access-Control-Allow-Origin",  "*");
        res.setHeader("Access-Control-Allow-Methods", "POST, OPTIONS");
        res.setHeader("Access-Control-Allow-Headers", "Content-Type");
    }

    // ── Helper: Activity logging (stub) ───────────────────────────────
    private void logActivity(int studentId, int score) {
        // TODO: Connect to your database (MySQL via JDBC) and insert:
        // INSERT INTO gamesession (UserID, GameID, Score, MaxScore)
        //   VALUES (studentId, 999, score, 100);
        // INSERT INTO activitylog (UserID, ActivityType)
        //   VALUES (studentId, 'Completed Bill Architect (score: ' + score + ')');
        System.out.printf("LOG: Student %d scored %d/100 in Bill Architect%n", studentId, score);
    }
}
