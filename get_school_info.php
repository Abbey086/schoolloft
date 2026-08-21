<?php
require_once 'config.php';

// Check if school_id is provided
if (!isset($_GET['school_id']) || empty($_GET['school_id'])) {
    echo "No school ID provided.";
    exit;
}

$schoolId = $_GET['school_id'];
$schoolid = $schoolId;

$sts = $conn->prepare("SELECT COUNT(*) as count FROM students WHERE school_id = :si");
$sts->bindValue(":si",$schoolid,SQLITE3_TEXT);
$result = $sts->execute();
$result = $result->fetchArray(SQLITE3_ASSOC);
$students  = $result["count"];

$sts = $conn->prepare("SELECT COUNT(*) as count FROM teachers WHERE school_id = :si");
$sts->bindValue(":si", $schoolid,SQLITE3_TEXT);
$result = $sts->execute();
$result = $result->fetchArray(SQLITE3_ASSOC);
$teachers  = $result["count"];

$stsr = $conn->prepare("SELECT COUNT(*) as count FROM supports WHERE school_id = :si");
$stsr->bindValue(":si", $schoolid,SQLITE3_TEXT);
$resultr = $stsr->execute();
$resultr = $resultr->fetchArray(SQLITE3_ASSOC);
$supports  = $resultr["count"];



// Fetch school details
$stmt = $conn->prepare("SELECT * FROM schools WHERE school_id = :school_id");
$stmt->bindValue(':school_id', $schoolId, SQLITE3_TEXT);
$result = $stmt->execute();
$school = $result->fetchArray(SQLITE3_ASSOC);

if ($school):
?>
    <form onload="classes()" method="POST" id="editSchoolForm" class="p-2.5 ">
        <div class="mb-2 grid grid-cols-10 grid-rows-1">
          <img src="/admin/<?php echo htmlspecialchars($school['logo_url']); ?>" alt="No school badge set" class="bg-gray-200 rounded-lg col-span-3 md:col-span-4 *:border *:border-gray-400 aspect-square">
          <div class="col-span-7 md:col-span-6 grid grid-cols-3 md:grid-cols-2">
          <div class="flex flex-col col-span-1 justify-center items-center">
            <b class="text-3xl font-extrabold "><?php echo $students; ?></b>
            <span class="uppercase text-gray-400 text-xs">STUDENTS</span>
          </div>
          <div class="flex flex-col col-span-1 justify-center items-center">
            <b class="text-3xl font-extrabold "><?php echo $teachers; ?></b>
            <span class="uppercase text-gray-400 text-xs">TEACHERS</span>
          </div>
          <div class="flex flex-col col-span-1 justify-center items-center">
            <b class="text-3xl font-extrabold "><?php echo $supports; ?></b>
            <span class="uppercase text-gray-400 text-xs">supports</span>
          </div>
          <div class="flex flex-col col-span-1 justify-center items-center">
            <b id="cm"class="text-3xl font-extrabold "><?php echo array_count_values( explode(",",$school["classes"]))["count"]; ?></b>
            <span class="uppercase text-gray-400 text-xs">classes</span>
          </div>
            
          </div>
        </div>
        <div class="mb-2">
            <label onclick="classes()" class="uppercase text-gray-400 text-sm block form-label">School Name</label>
            <input type="text" name="school_name" class="form-control rounded outline-0 w-full p-2 border border-teal-400" value="<?php echo htmlspecialchars($school['school_name']); ?>" required>
        </div>
        <div class="mb-2">
            <label class="uppercase text-gray-400 text-sm block  form-label">Email</label>
            <input type="email" name="email" class="form-control   rounded outline-0 w-full p-2 border border-teal-400" value="<?php echo htmlspecialchars($school['email']); ?>" required>
        </div>
        
            <label class="uppercase text-gray-400 text-sm block mb-0.5  w-full form-label">Classes</label>
        <div class="mb-2 flex flex-wrap gap-1.5" id="cd">
          <?php
          $o1 = " ".str_ireplace(",",", ",str_ireplace("'","",$school["classes"])).",";
          $o2 = str_ireplace(" ","<span class='bg-gray-100 border border-teal-500 rounded p-1.5'>",$o1);
          echo str_ireplace(",","</span>",$o2);          ?>
        </div>
        <div class="mb-2">
            <label class="uppercase text-gray-400 text-sm block  form-label">Status</label>
            <select name="status" class="rounded outline-0 w-full p-2 border border-teal-400 form-select">
                <option value="active" <?php if ($school['status'] === 'active') echo 'selected'; ?>>Active</option>
                <option value="pending" <?php if ($school['status'] === 'pending') echo 'selected'; ?>>Pending</option>
            </select>
        </div>
            <label class="uppercase text-gray-400 text-sm block  form-label">school id</label>
        <input  name="school_id" class="rounded outline-0 w-full p-2 border border-teal-400" value="<?php echo htmlspecialchars($school['school_id']); ?>" readonly>
        <input  name="id" class="hidden" value="<?php echo htmlspecialchars($school['id']); ?>">
        
            <label class="uppercase text-gray-400 text-sm block  form-label">password</label>
        <input  name="password" class="rounded outline-0 w-full p-2 border border-teal-400">
        
        <div class="d-flex justify-content-between mt-3">
            <button type="submit" class="btn btn-primary rounded py-2.5 px-3.5 bg-teal-500 text-white" name="update_school">Save Changes</button>
            <button type="button" class="btn btn-danger rounded py-2.5 px-3.5 bg-red-500 text-white" onclick="deleteSchool('<?php echo $school['school_id']; ?>')">Delete</button>
            <d class="hidden" id="cc">
              { "ccc":[
              <?php 
             echo str_ireplace("'","\"",$school["classes"]);
              ?>]
              }
            </d>
        
      
        </div>
    </form>
    <script>
    // Handle edit form
  document.getElementById("c").innerText = document.getElementById("c").innerText[2]
      document.getElementById('editSchoolForm').addEventListener('submit', function(e) {
        e.preventDefault();
        const formData = new FormData(this);
        fetch('update_school.php', {
            method: 'POST',
            body: formData
        })
        .then(res => res.text())
        .then(response => {
            alert(response);
            location.reload();
        })
        .catch(() => alert('Error updating school.'));
    });

    
    // Handle delete
    function deleteSchool(schoolId) {
        if (confirm("Are you sure you want to delete this school?")) {
            fetch('delete_school.php?school_id=' + encodeURIComponent(schoolId), {
                method: 'GET'
            })
            .then(res => res.text())
            .then(response => {
                alert(response);
                location.reload();
            })
            .catch(() => alert('Error deleting school.'));
        }
    }
    </script>

<?php else: ?>
    <p>School not found.</p>
<?php endif; ?>