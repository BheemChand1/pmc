<?php
/**
 * BILLING SCORE CONDITIONS - QUICK START GUIDE
 * 
 * This document provides instructions on how to set up and use the
 * Score-Based Billing Deductions feature in the PMC system.
 */
?>

<!DOCTYPE html>
<html>
<head>
    <title>Billing Score Conditions - Setup Guide</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            line-height: 1.6;
            color: #333;
            max-width: 1000px;
            margin: 0 auto;
            padding: 20px;
            background: #f5f5f5;
        }
        .container {
            background: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        h1 {
            color: #2c3e50;
            border-bottom: 3px solid #3498db;
            padding-bottom: 10px;
        }
        h2 {
            color: #34495e;
            margin-top: 30px;
        }
        h3 {
            color: #7f8c8d;
        }
        .step {
            background: #ecf0f1;
            padding: 15px;
            margin: 15px 0;
            border-left: 4px solid #3498db;
            border-radius: 4px;
        }
        .highlight {
            background: #ffffcc;
            padding: 15px;
            border-radius: 4px;
            margin: 15px 0;
        }
        .example {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 4px;
            font-family: monospace;
            margin: 15px 0;
            overflow-x: auto;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin: 15px 0;
        }
        th, td {
            border: 1px solid #ddd;
            padding: 12px;
            text-align: left;
        }
        th {
            background: #3498db;
            color: white;
        }
        tr:nth-child(even) {
            background: #f9f9f9;
        }
        .warning {
            background: #fff3cd;
            border: 1px solid #ffc107;
            padding: 15px;
            border-radius: 4px;
            margin: 15px 0;
        }
        .success {
            background: #d4edda;
            border: 1px solid #28a745;
            padding: 15px;
            border-radius: 4px;
            margin: 15px 0;
        }
        code {
            background: #f4f4f4;
            padding: 2px 6px;
            border-radius: 3px;
            font-family: monospace;
        }
        ul, ol {
            margin: 10px 0;
            padding-left: 30px;
        }
        li {
            margin: 8px 0;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>📊 Billing Score Conditions - Setup & Usage Guide</h1>
        
        <div class="highlight">
            <strong>Overview:</strong> This feature allows you to automatically deduct billing amounts based on 
            contractor performance scores. For example, if a contractor's performance score is below 85%, 
            you can automatically apply a 5% or 10% deduction from their monthly billing.
        </div>

        <h2>1️⃣ Step 1: Initialize Database Table</h2>
        
        <div class="step">
            <h3>Accessing the Setup Page</h3>
            <ol>
                <li>Log in to the Admin Panel</li>
                <li>In the left sidebar, click on <strong>"Billing"</strong> menu</li>
                <li>Select <strong>"Setup Database"</strong></li>
                <li>You will see the database status: "Not Created" or "Exists"</li>
            </ol>
        </div>

        <div class="step">
            <h3>Creating the Database Table</h3>
            <ol>
                <li>If the table doesn't exist, click the <strong>"Create Database Table"</strong> button</li>
                <li>A success message will appear if the table is created successfully</li>
                <li>The status will change to "✓ Exists"</li>
            </ol>
        </div>

        <div class="step">
            <h3>Adding Sample Data (Optional)</h3>
            <ol>
                <li>After the table is created, you can optionally add sample data for testing</li>
                <li>Click <strong>"Insert Sample Data"</strong> button</li>
                <li>This will add 3 sample conditions for station ID 1:
                    <table>
                        <tr>
                            <th>Score Range</th>
                            <th>Deduction %</th>
                            <th>Description</th>
                        </tr>
                        <tr>
                            <td>85 - 100</td>
                            <td>0%</td>
                            <td>Excellent Performance</td>
                        </tr>
                        <tr>
                            <td>70 - 84.99</td>
                            <td>5%</td>
                            <td>Good Performance</td>
                        </tr>
                        <tr>
                            <td>0 - 69.99</td>
                            <td>10%</td>
                            <td>Poor Performance</td>
                        </tr>
                    </table>
                </li>
            </ol>
        </div>

        <h2>2️⃣ Step 2: Configure Billing Conditions for Each Station</h2>
        
        <div class="step">
            <h3>Accessing Score Conditions Page</h3>
            <ol>
                <li>In the Admin Sidebar, click <strong>"Billing"</strong></li>
                <li>Select <strong>"Score Conditions"</strong></li>
                <li>You will see a list of all stations</li>
            </ol>
        </div>

        <div class="step">
            <h3>Setting Up Conditions for a Station</h3>
            <ol>
                <li>Click the <strong>"Edit"</strong> button next to a station name</li>
                <li>You'll be taken to the condition setup page for that station</li>
                <li>Enter the score ranges and deduction percentages:
                    <div class="example">
                        Min Score: 85
                        Max Score: 100
                        Deduction %: 0
                        Description: Excellent Performance
                        Active: ☑ (checked)
                    </div>
                </li>
                <li>Click <strong>"Add New Condition"</strong> to add more ranges</li>
                <li>Set up multiple conditions as needed</li>
                <li>Click <strong>"Save Conditions"</strong> when done</li>
            </ol>
        </div>

        <div class="warning">
            <strong>⚠️ Important Notes:</strong>
            <ul>
                <li>Score ranges should NOT overlap (e.g., don't have two conditions with 70-85 range)</li>
                <li>All ranges should be continuous to cover 0-100 score range</li>
                <li>Deduction percentage ranges from 0% to 100%</li>
                <li>Only "Active" conditions will be applied in billing calculations</li>
            </ul>
        </div>

        <h2>3️⃣ Step 3: Understanding Score Calculation</h2>
        
        <div class="step">
            <h3>How Scores are Calculated</h3>
            <p>The system calculates an overall score from the following sources:</p>
            <table>
                <tr>
                    <th>Score Component</th>
                    <th>Source</th>
                    <th>Weight</th>
                </tr>
                <tr>
                    <td>Daily Surprise Visit Score</td>
                    <td>Surprise Visit Reports</td>
                    <td>Equal</td>
                </tr>
                <tr>
                    <td>Machine Report Score</td>
                    <td>Daily Machine Reports</td>
                    <td>Equal</td>
                </tr>
                <tr>
                    <td>Manpower Score</td>
                    <td>Manpower Reports</td>
                    <td>Equal</td>
                </tr>
                <tr>
                    <td>Cleanliness Score</td>
                    <td>Cleanliness Reports</td>
                    <td>Equal</td>
                </tr>
                <tr>
                    <td>Chemical Score</td>
                    <td>Chemical Reports</td>
                    <td>Equal</td>
                </tr>
                <tr>
                    <td>Feedback Score</td>
                    <td>Feedback Forms</td>
                    <td>Equal</td>
                </tr>
            </table>
            <p><strong>Final Score = Average of all available scores</strong></p>
        </div>

        <h2>4️⃣ Step 4: Viewing Billing Invoice with Score Deductions</h2>
        
        <div class="step">
            <h3>How Deductions Appear on Invoice</h3>
            <ol>
                <li>Contractors can view their monthly billing invoice</li>
                <li>The invoice will show a "PERFORMANCE SCORE ANALYSIS" section</li>
                <li>This section displays:
                    <ul>
                        <li>Total Calculated Score (the average of all available scores)</li>
                        <li>Applicable Range (e.g., "70 - 84.99")</li>
                        <li>Description (e.g., "Good Performance")</li>
                        <li>Deduction Applied (e.g., "5%")</li>
                    </ul>
                </li>
                <li>The final billing amount will be reduced by the deduction percentage</li>
            </ol>
        </div>

        <div class="example">
            <strong>Example Calculation:</strong>
            <br><br>
            Sanctioned Amount: ₹100,000<br>
            Total Payable (after penalties): ₹100,000<br>
            Total Score: 78% (falls in 70-85 range)<br>
            Deduction Applied: 5%<br>
            Score-Based Deduction: 100,000 × 5% = ₹5,000<br>
            Taxable Amount: 100,000 - 5,000 = ₹95,000<br>
            GST (18%): 95,000 × 18% = ₹17,100<br>
            <strong>Final Amount: ₹112,100</strong>
        </div>

        <h2>5️⃣ Common Scenarios</h2>
        
        <div class="step">
            <h3>Scenario 1: No Deduction for Excellent Performance</h3>
            <div class="example">
                Score: 92%<br>
                Condition: 85-100 = 0% deduction<br>
                Result: Full billing amount paid ✓
            </div>
        </div>

        <div class="step">
            <h3>Scenario 2: Partial Deduction for Good Performance</h3>
            <div class="example">
                Score: 76%<br>
                Condition: 70-85 = 5% deduction<br>
                Amount Before: ₹100,000<br>
                Deduction: ₹5,000<br>
                Amount After: ₹95,000
            </div>
        </div>

        <div class="step">
            <h3>Scenario 3: Higher Deduction for Poor Performance</h3>
            <div class="example">
                Score: 45%<br>
                Condition: 0-70 = 10% deduction<br>
                Amount Before: ₹100,000<br>
                Deduction: ₹10,000<br>
                Amount After: ₹90,000
            </div>
        </div>

        <h2>6️⃣ Best Practices</h2>
        
        <div class="success">
            <h3>✓ Do This:</h3>
            <ul>
                <li>Set up conditions that cover the entire 0-100 score range</li>
                <li>Use realistic and fair deduction percentages (0%, 5%, 10%, etc.)</li>
                <li>Add clear descriptions to help contractors understand the rules</li>
                <li>Only activate conditions that are currently in use</li>
                <li>Review and adjust conditions quarterly based on performance trends</li>
                <li>Keep score ranges non-overlapping</li>
            </ul>
        </div>

        <div class="warning">
            <h3>✗ Avoid This:</h3>
            <ul>
                <li>Overlapping score ranges (causes confusion and unpredictable results)</li>
                <li>Setting unrealistic deduction percentages</li>
                <li>Leaving gaps in score ranges (e.g., 85-100 and 65-84)</li>
                <li>Not documenting your scoring criteria</li>
                <li>Changing conditions mid-month (causes invoice discrepancies)</li>
            </ul>
        </div>

        <h2>7️⃣ Troubleshooting</h2>
        
        <div class="step">
            <h3>Q: Why isn't the deduction showing on the invoice?</h3>
            <p><strong>A:</strong> Check that:</p>
            <ul>
                <li>The database table exists (check Setup Database page)</li>
                <li>Conditions are created and marked as "Active"</li>
                <li>The condition range matches the contractor's calculated score</li>
                <li>The score is being calculated (at least one report type has data)</li>
            </ul>
        </div>

        <div class="step">
            <h3>Q: How do I modify existing conditions?</h3>
            <p><strong>A:</strong> Go to "Score Conditions" in the Billing menu, select the station, 
            edit the conditions, and click "Save Conditions". All changes take effect immediately 
            on future invoices.</p>
        </div>

        <div class="step">
            <h3>Q: Can I have different conditions for different stations?</h3>
            <p><strong>A:</strong> Yes! Each station can have its own unique billing condition rules. 
            This allows flexibility based on station-specific requirements.</p>
        </div>

        <h2>📋 Database Table Structure</h2>
        
        <p>The <code>pmc_billing_score_conditions</code> table contains:</p>
        <table>
            <tr>
                <th>Column</th>
                <th>Type</th>
                <th>Description</th>
            </tr>
            <tr>
                <td>id</td>
                <td>INT (Primary Key)</td>
                <td>Unique condition ID</td>
            </tr>
            <tr>
                <td>station_id</td>
                <td>INT (Foreign Key)</td>
                <td>Reference to pmc_station table</td>
            </tr>
            <tr>
                <td>min_score</td>
                <td>DECIMAL(5,2)</td>
                <td>Minimum score for this range (0-100)</td>
            </tr>
            <tr>
                <td>max_score</td>
                <td>DECIMAL(5,2)</td>
                <td>Maximum score for this range (0-100)</td>
            </tr>
            <tr>
                <td>deduction_percentage</td>
                <td>DECIMAL(5,2)</td>
                <td>Percentage to deduct from billing (0-100)</td>
            </tr>
            <tr>
                <td>description</td>
                <td>VARCHAR(255)</td>
                <td>Description of this condition</td>
            </tr>
            <tr>
                <td>is_active</td>
                <td>TINYINT(1)</td>
                <td>1 = Active, 0 = Inactive</td>
            </tr>
            <tr>
                <td>created_at</td>
                <td>TIMESTAMP</td>
                <td>When the record was created</td>
            </tr>
            <tr>
                <td>updated_at</td>
                <td>TIMESTAMP</td>
                <td>When the record was last updated</td>
            </tr>
        </table>

        <h2>🎯 Summary</h2>
        
        <div class="highlight">
            <ol>
                <li><strong>Setup Database:</strong> Run the database setup to create the table</li>
                <li><strong>Configure Conditions:</strong> Set up score-based deduction rules for each station</li>
                <li><strong>Test on Invoice:</strong> Generate a billing invoice to verify the deductions appear correctly</li>
                <li><strong>Monitor & Adjust:</strong> Review performance trends and adjust conditions as needed</li>
            </ol>
        </div>

        <div class="success">
            <strong>✓ You're all set!</strong> The score-based billing deduction system is now ready to use. 
            Contractors will see fair billing amounts based on their actual performance scores.
        </div>
    </div>
</body>
</html>
